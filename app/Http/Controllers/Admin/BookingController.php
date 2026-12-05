<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentProvider;
use App\Enums\RefundStatus;
use App\Enums\RoomStatus;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\RoomUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBookingRequest;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Room;
use App\Notifications\ReviewInvite;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\Payments\PaymentService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    ) {}

    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewAny', Booking::class);

        $bookings = Booking::query()
            ->with(['room.roomType', 'guest', 'user'])
            ->when($request->string('status')->toString(), fn ($query, string $status) => $query->where('status', $status))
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

        $start = Carbon::parse($request->input('start', now()->startOfWeek()->toDateString()))->startOfDay();
        $days = max(7, min(31, $request->integer('days', 14)));
        $end = $start->copy()->addDays($days - 1)->endOfDay();

        $rooms = Room::query()
            ->with(['roomType', 'bookings' => function ($query) use ($start, $end): void {
                $query->with(['guest', 'user'])
                    ->whereIn('status', [
                        BookingStatus::Pending,
                        BookingStatus::Confirmed,
                        BookingStatus::CheckedIn,
                    ])
                    ->whereDate('check_in', '<=', $end->toDateString())
                    ->whereDate('check_out', '>', $start->toDateString())
                    ->orderBy('check_in');
            }])
            ->orderBy('number')
            ->get()
            ->map(fn (Room $room) => [
                'id' => $room->id,
                'number' => $room->number,
                'roomType' => $room->roomType?->name,
                'status' => $room->status?->value,
                'bookings' => $room->bookings->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'reference' => $booking->reference,
                    'guestName' => $booking->guest?->full_name ?? $booking->user?->name ?? 'Guest',
                    'checkIn' => $booking->check_in?->toDateString(),
                    'checkOut' => $booking->check_out?->toDateString(),
                    'status' => $booking->status->value,
                    'statusLabel' => $booking->status->label(),
                ])->values()->all(),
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
        ]);
    }

    public function store(SaveBookingRequest $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', Booking::class);

        $room = Room::query()->findOrFail($request->integer('room_id'));
        $status = BookingStatus::from($request->string('status')->toString());

        try {
            $booking = $this->bookings->create(
                hotel: currentHotel(),
                room: $room,
                checkIn: Carbon::parse($request->input('check_in'))->startOfDay(),
                checkOut: Carbon::parse($request->input('check_out'))->startOfDay(),
                guest: [
                    'full_name' => $request->string('full_name')->toString(),
                    'email' => $request->input('email'),
                    'phone' => $request->input('phone'),
                    'address' => $request->input('address'),
                    'nationality' => $request->input('nationality'),
                ],
                adults: $request->integer('adults'),
                children: $request->integer('children', 0),
                notes: $request->input('notes'),
                user: null,
                createdBy: $request->user(),
                source: BookingSource::from($request->string('source')->toString()),
                status: $status,
                promoCode: $request->string('promo_code')->toString() ?: null,
            );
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

        $data = $request->validate([
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'pin' => ['nullable', 'string'],
        ]);

        $provider = PaymentProvider::from($data['provider']);
        $amount = (float) $data['amount'];

        try {
            $payment = $provider === PaymentProvider::Wallet
                ? $this->payments->payBookingWithWallet(
                    booking: $model,
                    amount: $amount,
                    actor: $request->user(),
                    pin: $data['pin'] ?? null,
                )
                : $this->payments->recordOfflineBookingPayment(
                    booking: $model,
                    provider: $provider,
                    amount: $amount,
                    createdBy: $request->user(),
                );
        } catch (PaymentGatewayException $exception) {
            return back()->withErrors(['payment' => $exception->getMessage()])->withInput();
        }

        $this->audit(
            $request,
            $model,
            'booking.payment_recorded',
            'Recorded '.$provider->label().' payment of '.number_format((float) $payment->amount, 2).' for '.$model->reference.'.',
            ['payment_reference' => $payment->reference],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment recorded.')]);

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
        $model->fill([
            'room_id' => $newRoom->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => $data['adults'],
            'children' => $data['children'] ?? 0,
            'notes' => $data['notes'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
        ])->save();

        if ($oldRoomId !== $newRoom->id && $model->status === BookingStatus::CheckedIn) {
            Room::query()->whereKey($oldRoomId)->update(['status' => RoomStatus::Cleaning]);
            $newRoom->update(['status' => RoomStatus::Occupied]);
        }

        $this->audit($request, $model, 'booking.updated', 'Updated booking '.$model->reference.'.');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Booking updated.')]);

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

        $model->forceFill([
            'status' => BookingStatus::CheckedOut,
            'checked_out_at' => now(),
        ])->save();
        $model->room?->update(['status' => RoomStatus::Cleaning]);

        $this->audit($request, $model, 'booking.checked_out', 'Checked out booking '.$model->reference.'.');
        $this->sendReviewInvite($model);

        if ($model->outstandingAmount() > 0.01) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => __('Guest checked out with an outstanding balance of :amount.', [
                    'amount' => number_format($model->outstandingAmount(), 2),
                ]),
            ]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Guest checked out.')]);
        }

        return back();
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
                'source' => $charge->source,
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
