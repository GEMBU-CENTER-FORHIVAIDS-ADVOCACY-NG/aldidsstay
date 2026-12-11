<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RefundDestination;
use App\Enums\RefundStatus;
use App\Enums\RoomStatus;
use App\Enums\TeamPermission;
use App\Enums\WalletTransactionCategory;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\RoomUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBookingRequest;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Room;
use App\Models\User;
use App\Notifications\BookingPaymentLink;
use App\Notifications\ReviewInvite;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\Housekeeping\HousekeepingService;
use App\Services\Payments\PaymentService;
use App\Services\PriceCalculator;
use App\Services\Wallets\WalletService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly AvailabilityService $availability,
        private readonly PaymentService $payments,
        private readonly PriceCalculator $prices,
        private readonly WalletService $wallets,
    ) {}

    public function index(string $currentTeam, Request $request): Response
    {
        if ($request->query('view') !== 'list') {
            return $this->calendar($currentTeam, $request);
        }

        Gate::authorize('viewAny', Booking::class);

        $date = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ])['date'] ?? today()->toDateString();

        $bookings = Booking::query()
            ->with(['room.roomType', 'guest', 'user'])
            ->when($request->string('status')->toString(), fn ($query, string $status) => $query->where('status', $status))
            ->where(fn ($query) => $query
                ->whereDate('check_in', $date)
                ->orWhereDate('check_out', $date))
            ->when($request->string('q')->toString(), function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('reference', 'like', '%'.$search.'%')
                        ->orWhereHas('guest', fn ($guest) => $guest
                            ->where('full_name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%')
                            ->orWhere('phone', 'like', '%'.$search.'%'))
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Booking $booking) => $this->data($booking));

        return Inertia::render('admin/bookings/index', [
            'bookings' => $bookings,
            'filters' => [
                'q' => $request->string('q')->toString(),
                'status' => $request->string('status')->toString(),
                'date' => $date,
            ],
            'statuses' => collect(BookingStatus::cases())
                ->map(fn (BookingStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                ->values()
                ->all(),
        ]);
    }

    public function calendar(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Booking::class);

        $start = Carbon::parse($request->input('start', today()->toDateString()))->startOfDay();
        $days = max(7, min(31, $request->integer('days', 7)));
        $end = $start->copy()->addDays($days - 1)->endOfDay();
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        $rooms = Room::query()
            ->with(['roomType', 'bookings' => function ($query) use ($start, $end): void {
                $query->with(['guest', 'user'])
                    ->whereIn('status', [
                        BookingStatus::Pending,
                        BookingStatus::Confirmed,
                        BookingStatus::CheckedIn,
                    ])
                    ->whereDate('check_in', '<=', $end->toDateString())
                    ->whereDate('check_out', '>=', $start->toDateString())
                    ->orderBy('check_in');
            }])
            ->orderBy('number')
            ->get()
            ->map(fn (Room $room) => [
                'id' => $room->id,
                'number' => $room->number,
                'roomType' => $room->roomType?->name,
                'status' => $room->status?->value,
                'bookings' => $room->bookings->map(function (Booking $booking) use ($startDate, $endDate): array {
                    $checkIn = $booking->check_in?->toDateString();
                    $checkOut = $booking->check_out?->toDateString();

                    $calendarDate = match (true) {
                        $checkIn >= $startDate && $checkIn <= $endDate => $checkIn,
                        $checkOut >= $startDate && $checkOut <= $endDate => $checkOut,
                        default => $startDate,
                    };

                    return [
                        'id' => $booking->id,
                        'reference' => $booking->reference,
                        'guestName' => $booking->guest?->full_name ?? $booking->user?->name ?? 'Guest',
                        'checkIn' => $checkIn,
                        'checkOut' => $checkOut,
                        'calendarDate' => $calendarDate,
                        'calendarEvent' => match ($calendarDate) {
                            $checkIn => 'Check-in',
                            $checkOut => 'Check-out',
                            default => 'In-house',
                        },
                        'status' => $booking->status->value,
                        'statusLabel' => $booking->status->label(),
                    ];
                })->values()->all(),
            ])
            ->values()
            ->all();

        $dates = collect(range(0, $days - 1))
            ->map(fn (int $offset) => $start->copy()->addDays($offset)->toDateString())
            ->values()
            ->all();

        return Inertia::render('admin/bookings/calendar', [
            'rooms' => $rooms,
            'dates' => $dates,
            'start' => $start->toDateString(),
            'days' => $days,
        ]);
    }

    public function create(string $currentTeam): Response
    {
        Gate::authorize('create', Booking::class);

        return Inertia::render('admin/bookings/form', [
            'booking' => null,
            'rooms' => $this->roomOptions(),
            'statuses' => $this->statusOptions(),
            'sources' => $this->sourceOptions(),
            'guests' => Guest::query()
                ->orderBy('full_name')
                ->limit(200)
                ->get(['id', 'full_name', 'email', 'phone'])
                ->map(fn (Guest $guest) => [
                    'id' => $guest->id,
                    'name' => $guest->full_name,
                    'email' => $guest->email,
                    'phone' => $guest->phone,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(SaveBookingRequest $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', Booking::class);

        $room = Room::query()->findOrFail($request->integer('room_id'));
        $status = BookingStatus::from($request->string('status')->toString());

        if ($request->filled('rate_override')) {
            abort_unless(
                $request->user()?->hasHotelPermission(TeamPermission::ApproveDiscounts, currentHotel()),
                403,
                'A manager must approve rate overrides.',
            );
        }
        $existingGuest = $request->integer('guest_id')
            ? Guest::query()->findOrFail($request->integer('guest_id'))
            : null;

        try {
            $booking = $this->bookings->create(
                hotel: currentHotel(),
                room: $room,
                checkIn: Carbon::parse($request->input('check_in'))->startOfDay(),
                checkOut: Carbon::parse($request->input('check_out'))->startOfDay(),
                guest: [
                    'full_name' => $existingGuest?->full_name ?? $request->string('full_name')->toString(),
                    'email' => $existingGuest?->email ?? $request->input('email'),
                    'phone' => $existingGuest?->phone ?? $request->input('phone'),
                    'address' => $existingGuest?->address ?? $request->input('address'),
                    'nationality' => $existingGuest?->nationality ?? $request->input('nationality'),
                ],
                adults: $request->integer('adults'),
                children: $request->integer('children', 0),
                notes: $request->input('notes'),
                user: $existingGuest?->user,
                createdBy: $request->user(),
                source: BookingSource::from($request->string('source')->toString()),
                status: $status,
                promoCode: $request->string('promo_code')->toString() ?: null,
                rateOverride: $request->filled('rate_override') ? (float) $request->input('rate_override') : null,
            );

            if ($request->filled('rate_override')) {
                $this->audit($request, $booking, 'booking.rate_overridden', 'Applied a manager rate override of '.number_format((float) $request->input('rate_override'), 2).' to booking '.$booking->reference.'.', [
                    'rate_override' => (float) $request->input('rate_override'),
                    'reason' => $request->string('rate_override_reason')->toString(),
                ]);
            }
        } catch (RoomUnavailableException) {
            return back()->withErrors(['room_id' => 'That room is not available for the selected dates.'])->withInput();
        }

        if ($status === BookingStatus::CheckedIn) {
            $booking->forceFill(['checked_in_at' => now()])->save();
            $booking->room?->update(['status' => RoomStatus::Occupied]);
        }

        if ($request->filled('internal_notes')) {
            $booking->forceFill(['internal_notes' => $request->input('internal_notes')])->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Booking created.')]);

        return to_route('admin.bookings.show', [$currentTeam, $booking->id]);
    }

    public function show(string $currentTeam, string $booking): Response
    {
        $model = $this->find($booking);
        Gate::authorize('view', $model);

        return Inertia::render('admin/bookings/show', [
            'booking' => $this->data($model, true),
            'rooms' => $this->roomOptions(),
        ]);
    }

    public function folio(string $currentTeam, string $booking): Response
    {
        $model = $this->find($booking);
        Gate::authorize('view', $model);

        $hotel = $model->hotel ?? currentHotel();

        return Inertia::render('admin/bookings/folio', [
            'booking' => $this->data($model, true),
            'hotel' => [
                'name' => $hotel?->name ?? config('app.name'),
                'address' => data_get($hotel, 'address'),
                'phone' => data_get($hotel, 'phone'),
                'email' => data_get($hotel, 'email'),
                'currency' => $hotel?->currency ?: config('hotel.currency', 'NGN'),
            ],
        ]);
    }

    public function takePayment(Request $request, string $currentTeam, string $booking): RedirectResponse
    {
        $model = $this->find($booking);
        Gate::authorize('create', Payment::class);

        // Backward-compatible: accept a single payment or repeatable payments[] rows.
        if (! $request->has('payments')) {
            $request->merge([
                'payments' => [[
                    'provider' => $request->input('provider'),
                    'amount' => $request->input('amount'),
                ]],
            ]);
        }

        $data = $request->validate([
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.provider' => ['required', Rule::enum(PaymentProvider::class)],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $rows = collect($data['payments'])
            ->map(fn (array $row): array => [
                'provider' => PaymentProvider::from($row['provider']),
                'amount' => (float) $row['amount'],
            ])
            ->values();

        $total = (float) $rows->sum('amount');
        $outstanding = $model->outstandingAmount();
        if ($total > $outstanding + 0.01) {
            return back()
                ->withErrors(['payment' => 'The total payment amount cannot exceed the outstanding balance of '.number_format(max(0, $outstanding), 2).'.'])
                ->withInput();
        }

        try {
            DB::transaction(function () use ($rows, $model, $request): void {
                foreach ($rows as $row) {
                    $model->refresh();

                    $payment = $row['provider'] === PaymentProvider::Wallet
                        ? $this->payments->payBookingWithWallet(
                            booking: $model,
                            amount: $row['amount'],
                            actor: $request->user(),
                        )
                        : $this->payments->recordOfflineBookingPayment(
                            booking: $model,
                            provider: $row['provider'],
                            amount: $row['amount'],
                            createdBy: $request->user(),
                        );

                    $this->audit(
                        $request,
                        $model,
                        'booking.payment_recorded',
                        'Recorded '.$row['provider']->label().' payment of '.number_format((float) $payment->amount, 2).' for '.$model->reference.'.',
                        ['payment_reference' => $payment->reference],
                    );
                }
            });
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()])->withInput();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $rows->count() > 1 ? __('Payments recorded.') : __('Payment recorded.'),
        ]);

        return back();
    }

    public function update(Request $request, string $currentTeam, string $booking): RedirectResponse
    {
        $model = $this->find($booking);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')->where(fn ($q) => $q->where('team_id', currentHotelId()))],
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $newRoom = Room::query()->findOrFail($data['room_id']);
        $checkIn = Carbon::parse($data['check_in'])->startOfDay();
        $checkOut = Carbon::parse($data['check_out'])->startOfDay();
        $previousCheckOut = $model->check_out->copy();

        $conflict = Booking::query()
            ->where('id', '!=', $model->id)
            ->where('room_id', $newRoom->id)
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::CheckedIn])
            ->whereDate('check_in', '<', $checkOut->toDateString())
            ->whereDate('check_out', '>', $checkIn->toDateString())
            ->exists();

        if ($conflict) {
            return back()->withErrors(['room_id' => 'That room is not available for the selected dates.'])->withInput();
        }

        $oldRoomId = $model->room_id;
        $extensionPricing = $checkIn->toDateString() === $model->check_in->toDateString()
            && $checkOut->greaterThan($previousCheckOut)
            ? $this->prices->calculate($newRoom->roomType, $previousCheckOut, $checkOut, currentHotel())
            : null;

        DB::transaction(function () use ($data, $extensionPricing, $model, $newRoom, $checkIn, $checkOut, $previousCheckOut, $request): void {
            $model->fill([
                'room_id' => $newRoom->id,
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'adults' => $data['adults'],
                'children' => $data['children'] ?? 0,
                'notes' => $data['notes'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
            ])->save();

            if ($extensionPricing !== null && $extensionPricing['total'] > 0) {
                $nights = $extensionPricing['nights'];
                $model->charges()->create([
                    'team_id' => $model->team_id,
                    'description' => sprintf(
                        'Room extension: %d additional %s (%s to %s)',
                        $nights,
                        $nights === 1 ? 'night' : 'nights',
                        $previousCheckOut->toDateString(),
                        $checkOut->toDateString(),
                    ),
                    'amount' => $extensionPricing['total'],
                    'source' => 'room_extension',
                    'posted_by' => $request->user()?->id,
                ]);
            }
        });

        if ($oldRoomId !== $newRoom->id && $model->status === BookingStatus::CheckedIn) {
            Room::query()->whereKey($oldRoomId)->update(['status' => RoomStatus::Cleaning]);
            $newRoom->update(['status' => RoomStatus::Occupied]);
        }

        $extensionAdded = $extensionPricing !== null && $extensionPricing['total'] > 0;
        $this->audit(
            $request,
            $model,
            'booking.updated',
            'Updated booking '.$model->reference.'.',
            $extensionAdded ? [
                'room_extension_nights' => $extensionPricing['nights'],
                'room_extension_amount' => $extensionPricing['total'],
            ] : [],
        );
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $extensionAdded
                ? __('Booking updated and additional room charges were added to the guest folio.')
                : __('Booking updated.'),
        ]);

        return back();
    }

    public function noShow(Request $request, string $currentTeam, string $booking): RedirectResponse
    {
        $model = $this->find($booking);
        Gate::authorize('update', $model);
        abort_if(! in_array($model->status, [BookingStatus::Pending, BookingStatus::Confirmed], true), 422, 'Only pending or confirmed bookings can be marked as no-show.');

        $model->forceFill(['status' => BookingStatus::NoShow, 'cancelled_at' => now()])->save();
        $this->audit($request, $model, 'booking.no_show', 'Marked booking '.$model->reference.' as no-show.');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Booking marked as no-show.')]);

        return back();
    }

    public function sendPaymentLink(Request $request, string $currentTeam, string $booking): RedirectResponse
    {
        $model = $this->find($booking);
        Gate::authorize('update', $model);

        abort_if($model->outstandingAmount() <= 0.01, 422, 'This booking has no outstanding balance.');
        abort_if($model->status->isCancelled() || $model->status === BookingStatus::CheckedOut, 422, 'This booking cannot be paid.');

        $email = $model->guest?->email ?? $model->user?->email;
        abort_unless(filled($email), 422, 'This guest has no email address on file.');

        if ($model->user !== null) {
            $model->user->notify(new BookingPaymentLink($model));
        } else {
            Notification::route('mail', $email)->notify(new BookingPaymentLink($model));
        }

        $this->audit($request, $model, 'booking.payment_link_sent', 'Sent a payment link for booking '.$model->reference.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment link sent to the guest.')]);

        return back();
    }

    public function addCharge(Request $request, string $currentTeam, string $booking): RedirectResponse
    {
        $model = $this->find($booking);
        Gate::authorize('manageFolio', $model);

        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'source' => ['nullable', 'string', 'max:50'],
        ]);

        BookingCharge::create([
            'team_id' => $model->team_id,
            'booking_id' => $model->id,
            'description' => $data['description'],
            'amount' => $data['amount'],
            'source' => $data['source'] ?? 'manual',
            'posted_by' => $request->user()?->id,
        ]);

        $this->audit($request, $model, 'booking.charge_added', 'Added folio charge to '.$model->reference.'.');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Charge added.')]);

        return back();
    }

    public function checkIn(Request $request, string $currentTeam, string $booking): RedirectResponse
    {
        $model = $this->find($booking);
        Gate::authorize('checkIn', $model);

        abort_if($model->status !== BookingStatus::Confirmed, 422, 'Only confirmed bookings can be checked in.');

        $model->forceFill([
            'status' => BookingStatus::CheckedIn,
            'checked_in_at' => now(),
        ])->save();
        $model->room?->update(['status' => RoomStatus::Occupied]);

        $this->audit($request, $model, 'booking.checked_in', 'Checked in booking '.$model->reference.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Guest checked in.')]);

        return back();
    }

    public function checkOut(Request $request, string $currentTeam, string $booking): RedirectResponse
    {
        $model = $this->find($booking);
        Gate::authorize('checkIn', $model);

        abort_if($model->status !== BookingStatus::CheckedIn, 422, 'Only checked-in bookings can be checked out.');

        $refundAmount = 0.0;
        DB::transaction(function () use ($model, $request, &$refundAmount): void {
            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($model->id);
            abort_if($lockedBooking->status !== BookingStatus::CheckedIn, 422, 'Only checked-in bookings can be checked out.');

            $refundAmount = $this->refundUnusedNightsToWallet($lockedBooking, $request->user());

            $lockedBooking->forceFill([
                'status' => BookingStatus::CheckedOut,
                'checked_out_at' => now(),
            ])->save();
        });
        $model->refresh();
        $model->room?->update(['status' => RoomStatus::Cleaning]);

        if ($model->room !== null) {
            app(HousekeepingService::class)
                ->createForRoom($model->room, $model, 'normal', $request->user());
        }

        $this->audit(
            $request,
            $model,
            'booking.checked_out',
            'Checked out booking '.$model->reference.'.',
            $refundAmount > 0 ? ['wallet_refund_amount' => $refundAmount] : [],
        );
        $this->sendReviewInvite($model);

        if ($model->outstandingAmount() > 0.01) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => __('Guest checked out with an outstanding balance of :amount.', [
                    'amount' => number_format($model->outstandingAmount(), 2),
                ]),
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => $refundAmount > 0
                    ? __('Guest checked out. :amount was refunded to the guest wallet.', [
                        'amount' => number_format($refundAmount, 2),
                    ])
                    : __('Guest checked out.'),
            ]);
        }

        return back();
    }

    private function refundUnusedNightsToWallet(Booking $booking, ?User $actor): float
    {
        if ($booking->outstandingAmount() > 0.01) {
            return 0.0;
        }

        $today = today()->startOfDay();
        $scheduledNights = $booking->nights();
        $unusedNights = $today->lt($booking->check_out)
            ? min($scheduledNights, (int) $today->diffInDays($booking->check_out))
            : 0;

        if ($unusedNights === 0) {
            return 0.0;
        }

        $roomCharges = round(
            (float) $booking->total + (float) $booking->charges()->where('source', 'room_extension')->sum('amount'),
            2,
        );
        $amount = round($roomCharges * $unusedNights / $scheduledNights, 2);

        if ($amount <= 0) {
            return 0.0;
        }

        $hotel = $booking->hotel;
        if ($hotel === null) {
            return 0.0;
        }

        $user = $booking->user;
        $guest = $booking->guest;
        $wallet = $user !== null
            ? $this->wallets->walletForUser($hotel, $user)
            : ($guest !== null ? $this->wallets->walletForGuest($hotel, $guest) : null);

        if ($wallet === null) {
            return 0.0;
        }

        $remaining = $amount;
        $payments = $booking->payments()
            ->with('refunds')
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->orderBy('id')
            ->get();

        foreach ($payments as $payment) {
            $alreadyRefunded = (float) $payment->refunds
                ->where('status', RefundStatus::Completed)
                ->sum('amount');
            $available = round((float) $payment->amount - $alreadyRefunded, 2);
            $paymentRefund = min($remaining, $available);

            if ($paymentRefund <= 0) {
                continue;
            }

            $this->payments->refund(
                payment: $payment,
                amount: $paymentRefund,
                reason: sprintf('Early checkout: %d unused nights for booking %s.', $unusedNights, $booking->reference),
                processedBy: $actor,
                destination: RefundDestination::Wallet,
            );

            $remaining = round($remaining - $paymentRefund, 2);

            if ($remaining <= 0.01) {
                $remaining = 0.0;

                break;
            }
        }

        if ($remaining > 0) {
            $this->wallets->credit(
                wallet: $wallet,
                amount: $remaining,
                category: WalletTransactionCategory::Refund,
                reference: 'BOOKING-EARLY-CHECKOUT-'.$booking->id,
                source: $booking,
                description: 'Unused room nights refunded for booking '.$booking->reference,
                createdBy: $actor,
                meta: [
                    'booking_reference' => $booking->reference,
                    'unused_nights' => $unusedNights,
                    'scheduled_nights' => $scheduledNights,
                ],
            );

            $booking->refresh();
            $booking->forceFill([
                'deposit_paid' => max(0, round((float) $booking->deposit_paid - $remaining, 2)),
            ])->save();
        } else {
            $booking->refresh();
        }

        $booking->charges()->create([
            'team_id' => $booking->team_id,
            'description' => sprintf('Early checkout refund: %d unused nights', $unusedNights),
            'amount' => -$amount,
            'source' => 'early_refund',
            'posted_by' => $actor?->id,
        ]);

        return $amount;
    }

    public function cancel(Request $request, string $currentTeam, string $booking): RedirectResponse
    {
        $model = $this->find($booking);
        Gate::authorize('update', $model);

        abort_if($model->status->isCancelled(), 422, 'Booking is already cancelled.');
        abort_if($model->status === BookingStatus::CheckedOut, 422, 'Checked-out bookings cannot be cancelled.');

        $model->forceFill([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
        ])->save();

        $this->audit($request, $model, 'booking.cancelled', 'Cancelled booking '.$model->reference.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Booking cancelled.')]);

        return back();
    }

    private function sendReviewInvite(Booking $booking): void
    {
        $booking->loadMissing('hotel');
        $guest = $booking->guest()->withoutGlobalScopes()->first();
        $user = $booking->user()->withoutGlobalScopes()->first();

        if (Review::withoutHotelScope()->where('booking_id', $booking->id)->exists()) {
            return;
        }

        $email = $guest?->email ?? $user?->email;
        if (! $email) {
            return;
        }

        $notifiable = $user ?? Notification::route('mail', $email);
        $notifiable->notify(new ReviewInvite($booking));
    }

    private function find(string $id): Booking
    {
        return Booking::query()
            ->with(['room.roomType', 'guest', 'user', 'charges.poster', 'payments.refunds'])
            ->findOrFail($id);
    }

    /** @return array<int, array{value: int, label: string, status: string}> */
    private function roomOptions(): array
    {
        return Room::query()
            ->with('roomType')
            ->orderBy('number')
            ->get()
            ->map(fn (Room $room) => [
                'value' => $room->id,
                'label' => $room->number.' · '.($room->roomType?->name ?? 'Room'),
                'status' => $room->status?->value ?? 'available',
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array{value: string, label: string}> */
    private function statusOptions(): array
    {
        return collect(BookingStatus::cases())
            ->map(fn (BookingStatus $status) => ['value' => $status->value, 'label' => $status->label()])
            ->values()
            ->all();
    }

    /** @return array<int, array{value: string, label: string}> */
    private function sourceOptions(): array
    {
        return collect(BookingSource::cases())
            ->map(fn (BookingSource $source) => ['value' => $source->value, 'label' => $source->label()])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function data(Booking $booking, bool $detailed = false): array
    {
        $data = [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'statusLabel' => $booking->status->label(),
            'source' => $booking->source?->value,
            'sourceLabel' => $booking->source?->label(),
            'checkIn' => $booking->check_in?->toDateString(),
            'checkOut' => $booking->check_out?->toDateString(),
            'nights' => $booking->check_in && $booking->check_out
                ? (int) $booking->check_in->diffInDays($booking->check_out)
                : null,
            'adults' => $booking->adults,
            'children' => $booking->children,
            'roomId' => $booking->room_id,
            'roomNumber' => $booking->room?->number,
            'roomType' => $booking->room?->roomType?->name,
            'guestId' => $booking->guest_id,
            'guestName' => $booking->guest?->full_name ?? $booking->user?->name ?? 'Guest',
            'guestEmail' => $booking->guest?->email ?? $booking->user?->email,
            'guestPhone' => $booking->guest?->phone ?? $booking->user?->phone,
            'total' => (float) $booking->total,
            'depositPaid' => (float) $booking->deposit_paid,
            'outstanding' => $booking->outstandingAmount(),
            'createdAt' => $booking->created_at?->toDayDateTimeString(),
        ];

        if ($detailed) {
            $data['notes'] = $booking->notes;
            $data['internalNotes'] = $booking->internal_notes;
            $data['checkedInAt'] = $booking->checked_in_at?->toDayDateTimeString();
            $data['checkedOutAt'] = $booking->checked_out_at?->toDayDateTimeString();
            $data['cancelledAt'] = $booking->cancelled_at?->toDayDateTimeString();
            $data['charges'] = $booking->charges->map(fn ($charge) => [
                'id' => $charge->id,
                'description' => $charge->description,
                'amount' => (float) $charge->amount,
                'source' => match ($charge->source) {
                    'room_extension' => 'Room extension',
                    'early_refund' => 'Early checkout refund',
                    default => $charge->source,
                },
                'postedBy' => $charge->poster?->name,
                'createdAt' => $charge->created_at?->toDayDateTimeString(),
            ])->values()->all();

            $data['payments'] = $booking->payments->map(function (Payment $payment): array {
                $refunded = (float) $payment->refunds
                    ->where('status', RefundStatus::Completed)
                    ->sum('amount');

                return [
                    'id' => $payment->id,
                    'reference' => $payment->reference,
                    'provider' => $payment->provider?->value ?? '—',
                    'providerLabel' => $payment->provider?->label() ?? '—',
                    'status' => $payment->status?->value ?? 'pending',
                    'statusLabel' => $payment->status?->label() ?? 'Pending',
                    'amount' => (float) $payment->amount,
                    'paidAt' => $payment->paid_at?->toDayDateTimeString(),
                    'refunded' => $refunded,
                    'refundable' => $payment->status?->isSuccessful() === true
                        && $refunded < (float) $payment->amount - 0.01,
                    'refundToWallet' => $payment->provider === PaymentProvider::Wallet
                        || ! ($payment->provider?->isOnline() ?? false),
                    'refunds' => $payment->refunds->map(fn ($refund) => [
                        'id' => $refund->id,
                        'amount' => (float) $refund->amount,
                        'reason' => $refund->reason,
                        'status' => $refund->status?->value ?? 'pending',
                        'destination' => $refund->destination?->value ?? 'original',
                        'createdAt' => $refund->created_at?->toDayDateTimeString(),
                    ])->values()->all(),
                ];
            })->values()->all();
        }

        return $data;
    }

    private function audit(
        Request $request,
        Booking $booking,
        string $action,
        string $description,
        array $meta = [],
    ): void {
        AuditLog::create([
            'team_id' => $booking->team_id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'description' => $description,
            'meta' => array_merge([
                'booking_id' => $booking->id,
                'reference' => $booking->reference,
            ], $meta),
            'ip' => $request->ip(),
        ]);
    }
}
