<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundDestination;
use App\Enums\TeamRole;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\RoomUnavailableException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Api\V1\Concerns\ResolvesApiHotel;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForStaff;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSettings;
use App\Services\Wallets\WalletService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    use ResolvesApiHotel;

    public function __construct(
        private readonly BookingService $bookings,
        private readonly AvailabilityService $availability,
        private readonly PaymentService $payments,
        private readonly PaymentSettings $gateways,
        private readonly WalletService $wallets,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $validated = $request->validate([
            'room_id' => ['required_without:room_type_id', 'nullable', 'integer', Rule::exists('rooms', 'id')->where('team_id', $hotel->id)],
            'room_type_id' => ['required_without:room_id', 'nullable', 'integer', Rule::exists('room_types', 'id')->where(fn ($q) => $q->where('team_id', $hotel->id)->where('is_active', true))],
            'check_in' => ['required', 'date', 'after_or_equal:today'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc,dns', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'promo_code' => ['nullable', 'string', 'max:50'],
        ], [
            'email.email' => 'Please enter a valid email address.',
        ]);

        $checkIn = Carbon::parse($validated['check_in'])->startOfDay();
        $checkOut = Carbon::parse($validated['check_out'])->startOfDay();

        $room = $this->resolveRoom($hotel->id, $validated, $checkIn, $checkOut);

        $adults = (int) $validated['adults'];
        $children = (int) ($validated['children'] ?? 0);
        $capacity = $room->roomType->capacity;

        if ($adults + $children > $capacity) {
            throw ValidationException::withMessages([
                'children' => "This room accommodates up to {$capacity} people.",
            ]);
        }

        try {
            $booking = $this->bookings->create(
                hotel: $hotel,
                room: $room,
                checkIn: $checkIn,
                checkOut: $checkOut,
                guest: [
                    'full_name' => $validated['full_name'],
                    'email' => $validated['email'],
                    'phone' => $validated['phone'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'nationality' => $validated['nationality'] ?? null,
                ],
                adults: $adults,
                children: $children,
                notes: $validated['notes'] ?? null,
                user: null,
                createdBy: null,
                source: BookingSource::Online,
                status: BookingStatus::Pending,
                promoCode: $validated['promo_code'] ?? null,
            );
        } catch (RoomUnavailableException) {
            throw ValidationException::withMessages([
                'room_id' => 'That room is not available for the selected dates.',
            ]);
        }

        if ($booking->guest !== null) {
            $this->wallets->walletForGuest($hotel, $booking->guest);
        }

        Notification::route('mail', $validated['email'])->notify(new BookingConfirmed($booking));
        $this->notifyStaff($hotel, $booking);

        return response()->json([
            'data' => $this->bookingData($booking->loadMissing(['room.roomType', 'guest'])),
            'payment' => $this->paymentOptions($hotel, $booking),
        ], 201);
    }

    public function show(Request $request, string $hotelSlug, string $reference): JsonResponse
    {
        $this->hotel();
        $booking = $this->findBooking($reference);

        abort_unless($this->emailMatchesBooking($booking, $request->string('email')->toString() ?: null), 404, 'Booking not found.');

        $booking->loadMissing(['room.roomType', 'guest', 'user']);

        return response()->json([
            'data' => array_merge($this->bookingData($booking), [
                'payments' => $booking->payments()->latest()->get()->map(fn (Payment $payment) => [
                    'reference' => $payment->reference,
                    'provider' => $payment->provider?->value,
                    'provider_label' => $payment->provider?->label(),
                    'status' => $payment->status?->value,
                    'status_label' => $payment->status?->label(),
                    'amount' => (float) $payment->amount,
                    'currency' => $payment->currency,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                ])->values()->all(),
            ]),
            'payment' => $this->paymentOptions($booking->hotel ?? $this->hotel(), $booking),
        ]);
    }

    public function cancel(Request $request, string $hotelSlug, string $reference): JsonResponse
    {
        $this->hotel();
        $booking = $this->findBooking($reference);

        $email = $request->input('email', $request->query('email'));
        abort_unless($this->emailMatchesBooking($booking, is_string($email) ? $email : null), 404, 'Booking not found.');
        abort_if($booking->status->isCancelled(), 422, 'This booking is already cancelled.');
        abort_if($booking->status === BookingStatus::CheckedOut, 422, 'A completed stay cannot be cancelled.');

        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'internal_notes' => $booking->internal_notes,
        ]);

        Payment::query()
            ->where('payable_type', $booking->getMorphClass())
            ->where('payable_id', $booking->id)
            ->where('provider', PaymentProvider::Wallet)
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->get()
            ->each(function (Payment $payment): void {
                try {
                    $this->payments->refund(
                        payment: $payment,
                        amount: (float) $payment->amount,
                        reason: 'Booking cancelled — wallet payment reversed.',
                        processedBy: null,
                        destination: RefundDestination::Wallet,
                    );
                } catch (PaymentGatewayException|WalletException) {
                    // The booking still cancels; staff can resolve from admin.
                }
            });

        $guestEmail = $booking->guest?->email ?? $booking->user?->email;
        if (filled($guestEmail)) {
            Notification::route('mail', $guestEmail)
                ->notify(new BookingCancelled($booking, $request->string('reason')->toString() ?: null));
        }

        return response()->json(['data' => $this->bookingData($booking->fresh())]);
    }

    public function payInitialize(Request $request, string $hotelSlug, string $reference): JsonResponse
    {
        $hotel = $this->hotel();
        $booking = $this->findBooking($reference);

        abort_unless($this->emailMatchesBooking($booking, $request->input('email')), 404, 'Booking not found.');
        abort_if($booking->status->isCancelled() || $booking->status === BookingStatus::CheckedOut, 422, 'This booking cannot be paid.');

        $validated = $request->validate([
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
            'payment_type' => ['required', Rule::in(['deposit', 'full'])],
        ]);

        $provider = PaymentProvider::from($validated['provider']);
        abort_unless($provider->isOnline(), 422, 'Choose an online payment method.');

        $amount = $this->payments->bookingAmount($booking, $validated['payment_type']);
        $minimum = (float) Setting::get('payments.min_amount', config('hotel.min_topup_amount', 1000));
        abort_if($amount < $minimum, 422, 'The payment amount is below the hotel minimum.');

        try {
            $payment = $this->payments->createBookingPayment($booking, $provider, $amount, null);
            $callbackUrl = URL::temporarySignedRoute(
                'public.payments.callback',
                now()->addHours(6),
                ['hotel' => $hotel->slug, 'payment' => $payment->reference],
            );
            $checkout = $this->payments->initialize($payment, $callbackUrl, [
                'email' => $booking->guest?->email ?? $booking->user?->email,
                'name' => $booking->guest?->full_name ?? $booking->user?->name,
            ]);
        } catch (PaymentGatewayException $exception) {
            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        }

        return response()->json([
            'data' => [
                'checkout_url' => $checkout->checkoutUrl,
                'payment_reference' => $payment->reference,
                'provider' => $provider->value,
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
            ],
        ]);
    }

    /** @param  array<string, mixed>  $validated */
    private function resolveRoom(int $hotelId, array $validated, Carbon $checkIn, Carbon $checkOut): Room
    {
        if (! empty($validated['room_id'])) {
            return Room::query()->whereKey($validated['room_id'])->firstOrFail();
        }

        $type = RoomType::query()->findOrFail($validated['room_type_id']);
        $rooms = $this->availability->roomsFor($type, $checkIn, $checkOut);

        abort_if($rooms->isEmpty(), 422, 'No rooms of this type are available for the selected dates.');

        return $rooms->first();
    }

    private function findBooking(string $reference): Booking
    {
        return Booking::query()
            ->with(['room.roomType', 'guest', 'user'])
            ->where('reference', $reference)
            ->firstOrFail();
    }

    /** @return array<string, mixed>|null */
    private function paymentOptions($hotel, Booking $booking): ?array
    {
        if ($booking->status->isCancelled() || $booking->status === BookingStatus::CheckedOut || $booking->outstandingAmount() <= 0) {
            return null;
        }

        $providers = collect($this->gateways->available($hotel))
            ->map(fn ($config) => ['value' => $config->provider->value, 'label' => $config->provider->label()])
            ->values()->all();

        if ($providers === []) {
            return null;
        }

        try {
            $deposit = $this->payments->bookingAmount($booking, 'deposit');
        } catch (PaymentGatewayException) {
            return null;
        }

        return [
            'providers' => $providers,
            // Online gateway payments are full-outstanding only; the legacy
            // deposit_amount key is retained as an alias of full_amount.
            'deposit_amount' => $deposit,
            'full_amount' => $booking->outstandingAmount(),
            'currency' => $hotel->currency,
            'initialize_url' => url('/api/v1/hotels/'.$hotel->slug.'/bookings/'.$booking->reference.'/pay-initialize'),
        ];
    }

    private function notifyStaff($hotel, Booking $booking): void
    {
        $staff = $hotel->members()
            ->wherePivotIn('role', [TeamRole::Owner->value, TeamRole::Manager->value])
            ->get();

        if ($staff->isNotEmpty()) {
            Notification::send($staff, new NewBookingForStaff($booking));
        }
    }
}
