<?php

namespace App\Http\Controllers\Booking;

use App\Actions\Teams\CreateTeam;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundDestination;
use App\Enums\TeamPermission;
use App\Enums\TeamRole;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Offer;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForStaff;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\Messaging\SmsService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSettings;
use App\Services\PriceCalculator;
use App\Services\Wallets\WalletService;
use App\Services\Wallets\WalletSettings;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly BookingService $bookings,
        private readonly PriceCalculator $prices,
        private readonly PaymentSettings $paymentSettings,
        private readonly PaymentService $payments,
        private readonly WalletService $wallets,
        private readonly WalletSettings $walletSettings,
    ) {}

    private function hotel(): Team
    {
        $hotel = currentHotel();

        abort_unless($hotel !== null && $hotel->isPublic(), 404, 'Hotel not found.');

        return $hotel;
    }

    private function dates(Request $request): array
    {
        $checkIn = $request->date('check_in') ?? Carbon::tomorrow();
        $checkOut = $request->date('check_out') ?? $checkIn->copy()->addDays(2);

        if (! $checkOut->greaterThan($checkIn)) {
            $checkOut = $checkIn->copy()->addDay();
        }

        return [$checkIn->startOfDay(), $checkOut->startOfDay()];
    }

    public function create(Request $request): Response
    {
        $hotel = $this->hotel();
        [$checkIn, $checkOut] = $this->dates($request);
        $capacity = max(1, $request->integer('capacity', 2));
        $roomSlug = $request->string('room')->toString();

        $roomTypes = $this->availability->roomTypes($checkIn, $checkOut, $capacity);

        $selected = $roomSlug !== ''
            ? RoomType::query()->where('slug', $roomSlug)->first()
            : null;

        $rooms = $selected ? $this->availability->roomsFor($selected, $checkIn, $checkOut) : collect();
        $promoCode = $request->string('promo_code')->trim()->toString();
        $offer = $this->resolvePublicOffer($hotel, $promoCode);
        $pricing = $selected ? $this->prices->calculate($selected, $checkIn, $checkOut, $hotel, $offer) : null;

        return Inertia::render('public/booking/create', [
            'roomTypes' => $roomTypes->map(fn (RoomType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'slug' => $type->slug,
                'basePrice' => (float) $type->base_price,
                'capacity' => $type->capacity,
            ])->values()->all(),
            'selectedRoomType' => $selected ? [
                'id' => $selected->id,
                'name' => $selected->name,
                'slug' => $selected->slug,
                'basePrice' => (float) $selected->base_price,
                'capacity' => $selected->capacity,
            ] : null,
            'rooms' => $rooms->map(fn (Room $room) => [
                'id' => $room->id,
                'number' => $room->number,
                'floor' => $room->floor,
            ])->values()->all(),
            'pricing' => $pricing,
            'dates' => [
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkOut->toDateString(),
                'capacity' => $capacity,
            ],
            'promo' => [
                'code' => $promoCode !== '' ? $promoCode : null,
                'valid' => $offer !== null,
                'title' => $offer?->title,
                'discount' => $pricing['discount'] ?? 0,
            ],
            'currency' => $hotel->currency,
        ]);
    }

    public function store(StoreBookingRequest $request): RedirectResponse
    {
        $hotel = $this->hotel();
        $room = Room::query()->findOrFail($request->integer('room_id'));
        $checkIn = Carbon::parse($request->input('check_in'))->startOfDay();
        $checkOut = Carbon::parse($request->input('check_out'))->startOfDay();
        $adults = $request->integer('adults');
        $children = $request->integer('children', 0);

        $capacity = $room->roomType->capacity;

        if ($adults + $children > $capacity) {
            throw ValidationException::withMessages([
                'children' => "This room accommodates up to {$capacity} people. Please reduce the number of adults or children.",
            ]);
        }

        $user = $request->user();

        if (! $user && $request->boolean('create_account')) {
            $user = User::create([
                'name' => $request->string('full_name')->toString(),
                'email' => $request->string('email')->toString(),
                'password' => Hash::make($request->string('password')->toString()),
            ]);

            app(CreateTeam::class)->handle($user, $user->name."'s Team", isPersonal: true);

            Auth::login($user);
        }

        $booking = $this->bookings->create(
            hotel: $hotel,
            room: $room,
            checkIn: $checkIn,
            checkOut: $checkOut,
            guest: [
                'full_name' => $request->string('full_name')->toString() ?: null,
                'email' => $request->string('email')->toString() ?: null,
                'phone' => $request->string('phone')->toString() ?: null,
                'address' => $request->string('address')->toString() ?: null,
                'nationality' => $request->string('nationality')->toString() ?: null,
            ],
            adults: $adults,
            children: $children,
            notes: $request->string('notes')->toString() ?: null,
            user: $user,
            createdBy: $request->user(),
            source: BookingSource::Online,
            status: BookingStatus::Pending,
            promoCode: $request->string('promo_code')->toString() ?: null,
        );

        $guestEmail = $request->string('email')->toString() ?: $user?->email;

        if ($user) {
            $user->notify(new BookingConfirmed($booking));
        } elseif ($guestEmail) {
            Notification::route('mail', $guestEmail)->notify(new BookingConfirmed($booking));
        }

        $this->notifyStaff($hotel, $booking);

        app(SmsService::class)->sendSms(
            $booking->guest?->phone ?? $user?->phone,
            "Your booking {$booking->reference} at {$hotel->name} is received. Check-in {$booking->check_in?->toFormattedDateString()}.",
        );

        if ($user !== null) {
            $this->wallets->walletForUser($hotel, $user);
        } elseif ($booking->guest !== null) {
            $this->wallets->walletForGuest($hotel, $booking->guest);
        }

        return redirect()->to(URL::temporarySignedRoute(
            'public.booking.confirmation',
            now()->addDays(7),
            ['hotel' => $hotel->slug, 'booking' => $booking->reference],
        ));
    }

    public function confirmation(Request $request, string $hotel, string $booking): Response
    {
        $hotel = $this->hotel();
        $booking = $this->findBooking($booking);
        $user = $request->user();
        $canManage = $user !== null && (
            $booking->user_id === $user->id
            || $user->hasHotelPermission(TeamPermission::ViewReports, $hotel)
        );

        abort_unless($request->hasValidSignature() || $canManage, 403);

        return Inertia::render('public/booking/confirmation', [
            'booking' => $this->bookingData($booking),
            'canManage' => $canManage,
            'printUrl' => URL::temporarySignedRoute(
                'public.bookings.print',
                now()->addDays(7),
                ['hotel' => $hotel->slug, 'booking' => $booking->reference],
            ),
            'payment' => $this->paymentOption($hotel, $booking),
            'walletPayment' => $this->walletPaymentOption($hotel, $booking),
        ]);
    }

    public function guestDashboard(): Response
    {
        $hotel = $this->hotel();
        $user = auth()->user();

        $bookings = Booking::query()
            ->where('user_id', $user?->id)
            ->with(['room.roomType', 'guest'])
            ->latest()
            ->limit(5)
            ->get();

        $wallet = null;
        $recentTransactions = [];

        if ($user) {
            $walletModel = $this->wallets->walletForUser($hotel, $user);
            $wallet = [
                'balance' => (float) $walletModel->balance,
                'status' => $walletModel->status?->value,
            ];
            $recentTransactions = $walletModel->transactions()
                ->latest()
                ->limit(5)
                ->get()
                ->map(fn ($transaction) => [
                    'id' => $transaction->id,
                    'reference' => $transaction->reference,
                    'type' => $transaction->type?->value,
                    'typeLabel' => $transaction->type?->label(),
                    'category' => $transaction->category?->label() ?? (string) $transaction->category,
                    'amount' => (float) $transaction->amount,
                    'balanceAfter' => (float) $transaction->balance_after,
                    'createdAt' => $transaction->created_at?->toDayDateTimeString(),
                ])->values()->all();
        }

        return Inertia::render('public/booking/dashboard', [
            'stats' => [
                'totalBookings' => Booking::query()->where('user_id', $user?->id)->count(),
                'upcomingBookings' => Booking::query()
                    ->where('user_id', $user?->id)
                    ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value])
                    ->whereDate('check_in', '>=', now()->toDateString())
                    ->count(),
                'openBookings' => Booking::query()
                    ->where('user_id', $user?->id)
                    ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value])
                    ->count(),
            ],
            'bookings' => $bookings->map(fn (Booking $booking) => $this->bookingData($booking))->values()->all(),
            'wallet' => $wallet,
            'transactions' => $recentTransactions,
            'links' => [
                'bookings' => route('public.bookings.index', $hotel->slug),
                'newBooking' => route('public.booking.create', $hotel->slug),
                'wallet' => route('public.wallet.index', $hotel->slug),
            ],
        ]);
    }

    public function index(): Response
    {
        $hotel = $this->hotel();

        return Inertia::render('public/booking/my-bookings', [
            'bookings' => Booking::query()
                ->where('user_id', auth()->id())
                ->with(['room.roomType', 'guest'])
                ->latest()
                ->paginate(10)
                ->withQueryString()
                ->through(fn (Booking $booking) => $this->bookingData($booking)),
        ]);
    }

    public function show(string $hotel, string $booking): Response
    {
        $this->hotel();
        $booking = $this->findBooking($booking);
        $this->authorizeGuestAccess($booking);

        $hotelModel = $this->hotel();

        return Inertia::render('public/booking/show', [
            'booking' => $this->bookingData($booking),
            'payments' => $booking->payments()->latest()->get()->map(fn (Payment $payment) => [
                'reference' => $payment->reference,
                'gatewayReference' => $payment->maskedGatewayReference(),
                'provider' => $payment->provider?->label() ?? '—',
                'status' => $payment->status?->value ?? 'pending',
                'statusLabel' => $payment->status?->label() ?? 'Pending',
                'amount' => (float) $payment->amount,
                'currency' => $payment->currency,
                'paidAt' => $payment->paid_at?->toDayDateTimeString(),
            ])->values()->all(),
            'payment' => $this->paymentOption($hotelModel, $booking),
        ]);
    }

    public function print(Request $request, string $hotel, string $booking): Response
    {
        $this->hotel();
        $booking = $this->findBooking($booking);

        abort_unless(
            $request->hasValidSignature() || $this->canAccessBooking($booking),
            403,
        );

        return Inertia::render('public/booking/print', [
            'booking' => $this->bookingData($booking),
        ]);
    }

    public function modify(Request $request, string $hotel, string $booking): RedirectResponse
    {
        $hotelModel = $this->hotel();
        $model = $this->findBooking($booking);
        $this->authorizeGuestAccess($model);

        abort_unless(
            in_array($model->status, [BookingStatus::Pending, BookingStatus::Confirmed], true),
            422,
            'Only pending or confirmed bookings can be modified.',
        );

        $validated = $request->validate([
            'check_in' => ['required', 'date', 'after_or_equal:today'],
            'check_out' => ['required', 'date', 'after:check_in'],
        ]);

        $checkIn = Carbon::parse($validated['check_in'])->startOfDay();
        $checkOut = Carbon::parse($validated['check_out'])->startOfDay();
        $room = $model->room;

        abort_if($room === null, 422, 'This booking has no room to modify.');
        abort_unless(
            $this->availability->isRoomAvailable($room, $checkIn, $checkOut, $model->id),
            422,
            'The room is not available for the new dates.',
        );

        $offer = $this->resolvePublicOffer($hotelModel, (string) ($model->promo_code ?? ''));
        $pricing = $this->prices->calculate($room->roomType, $checkIn, $checkOut, $hotelModel, $offer);
        $previousTotal = (float) $model->total;

        $model->forceFill([
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'subtotal' => $pricing['subtotal'],
            'discount' => $pricing['discount'],
            'tax' => $pricing['tax'],
            'service_charge' => $pricing['service_charge'],
            'total' => $pricing['total'],
        ])->save();

        if ($pricing['total'] > $previousTotal + 0.01) {
            $model->charges()->create([
                'team_id' => $model->team_id,
                'description' => 'Rate adjustment for modified dates ('.$checkIn->toDateString().' to '.$checkOut->toDateString().')',
                'amount' => round($pricing['total'] - $previousTotal, 2),
                'source' => 'room_extension',
                'posted_by' => $request->user()?->id,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Booking dates updated.')]);

        return back()->with('status', 'booking-modified');
    }

    public function cancel(Request $request, string $hotel, string $booking): RedirectResponse
    {
        $this->hotel();

        $booking = $this->findBooking($booking);
        $this->authorizeGuestAccess($booking);

        abort_if($booking->status->isCancelled(), 422, 'This booking is already cancelled.');
        abort_if($booking->status === BookingStatus::CheckedOut, 422, 'A completed stay cannot be cancelled.');

        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
        ]);

        // Return any wallet-funded payments so a cancelled stay leaves no
        // stale stored value tied to the reservation.
        Payment::query()
            ->where('payable_type', $booking->getMorphClass())
            ->where('payable_id', $booking->id)
            ->where('provider', PaymentProvider::Wallet)
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->get()
            ->each(function (Payment $payment) use ($request): void {
                try {
                    $this->payments->refund(
                        payment: $payment,
                        amount: (float) $payment->amount,
                        reason: 'Booking cancelled — wallet payment reversed.',
                        processedBy: $request->user(),
                        destination: RefundDestination::Wallet,
                    );
                } catch (PaymentGatewayException|WalletException) {
                    // The booking still cancels; staff can resolve the refund
                    // from the payment admin page.
                }
            });

        $guestEmail = $booking->guest?->email ?? $booking->user?->email;

        if ($booking->user) {
            $booking->user->notify(new BookingCancelled($booking, $request->string('reason')->toString() ?: null));
        } elseif ($guestEmail) {
            Notification::route('mail', $guestEmail)
                ->notify(new BookingCancelled($booking, $request->string('reason')->toString() ?: null));
        }

        return back()->with('status', 'booking-cancelled');
    }

    private function authorizeGuestAccess(Booking $booking): void
    {
        abort_unless($this->canAccessBooking($booking), 403);
    }

    private function canAccessBooking(Booking $booking): bool
    {
        $user = auth()->user();

        return $user !== null && (
            $booking->user_id === $user->id
            || $user->hasHotelPermission(TeamPermission::ViewReports, currentHotel())
        );
    }

    /**
     * A signed POST target lets even a guest without an account pay the deposit.
     *
     * @return array<string, mixed>|null
     */
    private function paymentOption(Team $hotel, Booking $booking): ?array
    {
        if ($booking->status->isCancelled() || $booking->status === BookingStatus::CheckedOut) {
            return null;
        }

        $gateway = $this->paymentSettings->default($hotel);
        $outstanding = $booking->outstandingAmount();

        if ($gateway === null || $outstanding <= 0) {
            return null;
        }

        $minimum = (float) Setting::get('payments.min_amount', config('hotel.min_topup_amount', 1000));

        // Online gateway checkout is full-payment only: the amount due is
        // the booking total less anything already paid (₦190,000 total =>
        // ₦190,000 due; ₦57,000 already paid => ₦133,000 due).
        $type = 'full';
        $amount = $outstanding;

        if ($amount <= 0 || $amount < $minimum) {
            return null;
        }

        return [
            'url' => URL::temporarySignedRoute(
                'public.payments.booking.initialize',
                now()->addDays(7),
                ['hotel' => $hotel->slug, 'booking' => $booking->reference],
            ),
            'csrfToken' => csrf_token(),
            'amount' => $amount,
            'currency' => $hotel->currency ?: config('hotel.currency', 'NGN'),
            'provider' => $gateway->provider->value,
            'providerLabel' => $gateway->provider->label(),
            'type' => $type,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function walletPaymentOption(Team $hotel, Booking $booking): ?array
    {
        if (! $this->walletSettings->enabled($hotel)
            || $booking->status->isCancelled()
            || $booking->status === BookingStatus::CheckedOut) {
            return null;
        }

        $outstanding = $booking->outstandingAmount();

        if ($outstanding <= 0) {
            return null;
        }

        $wallet = $this->wallets->findForOwner($hotel, $booking->user, $booking->guest);

        if ($wallet === null || ! $wallet->isActive() || (float) $wallet->balance <= 0) {
            return null;
        }

        return [
            'balance' => (float) $wallet->balance,
            'currency' => $wallet->currency,
            'maxAmount' => round(min($outstanding, (float) $wallet->balance), 2),
            'url' => URL::temporarySignedRoute(
                'public.payments.booking.wallet',
                now()->addDays(7),
                ['hotel' => $hotel->slug, 'booking' => $booking->reference],
            ),
            'csrfToken' => csrf_token(),
            'walletUrl' => route('public.wallet.index', $hotel->slug),
        ];
    }

    private function notifyStaff(Team $hotel, Booking $booking): void
    {
        $staff = $hotel->members()
            ->wherePivotIn('role', [TeamRole::Owner->value, TeamRole::Manager->value])
            ->get();

        if ($staff->isNotEmpty()) {
            Notification::send($staff, new NewBookingForStaff($booking));
        }
    }

    /**
     * Resolve by reference inside the active hotel context. Implicit route
     * binding runs before ResolveHotelContext, so it cannot scope by hotel.
     */
    private function findBooking(string $reference): Booking
    {
        return Booking::query()->where('reference', $reference)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function bookingData(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'statusLabel' => $booking->status->label(),
            'checkIn' => $booking->check_in->toDateString(),
            'checkOut' => $booking->check_out->toDateString(),
            'nights' => $booking->nights(),
            'adults' => $booking->adults,
            'children' => $booking->children,
            'roomNumber' => $booking->room?->number,
            'roomType' => $booking->room?->roomType?->name ?? 'Room',
            'guestName' => $booking->guest?->full_name ?? $booking->user?->name ?? 'Guest',
            'subtotal' => (float) $booking->subtotal,
            'tax' => (float) $booking->tax,
            'serviceCharge' => (float) $booking->service_charge,
            'discount' => (float) $booking->discount,
            'promoCode' => $booking->promo_code,
            'total' => (float) $booking->total,
            'outstanding' => $booking->outstandingAmount(),
            'notes' => $booking->notes,
            'createdAt' => $booking->created_at?->toDayDateTimeString(),
        ];
    }

    private function resolvePublicOffer(Team $hotel, string $promoCode): ?Offer
    {
        if ($promoCode === '') {
            return null;
        }

        $offer = Offer::query()
            ->where('team_id', $hotel->id)
            ->whereRaw('LOWER(code) = ?', [strtolower($promoCode)])
            ->first();

        return $offer?->isActiveNow() ? $offer : null;
    }
}
