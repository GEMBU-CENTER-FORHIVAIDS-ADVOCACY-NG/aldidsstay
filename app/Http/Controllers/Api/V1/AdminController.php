<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Http\Controllers\Api\V1\Concerns\ResolvesApiHotel;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\Room;
use App\Models\RoomRateOverride;
use App\Models\RoomType;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin-side endpoints, authenticated per hotel with X-Api-Key: read lists
 * plus the booking upsert used by the offline copy's push sync.
 * The public/guest endpoints live in the sibling controllers.
 */
class AdminController extends Controller
{
    use ResolvesApiHotel;

    public function bookings(Request $request): JsonResponse
    {
        $this->hotel();

        $bookings = Booking::query()
            ->with(['room.roomType', 'guest', 'user', 'payments'])
            ->when($request->string('status')->toString(), fn ($q, string $status) => $q->where('status', $status))
            ->when($request->string('updated_since')->toString(), fn ($q, string $since) => $q->where('updated_at', '>=', $since))
            ->when($request->string('from')->toString(), fn ($q, string $from) => $q->whereDate('check_in', '>=', $from))
            ->when($request->string('to')->toString(), fn ($q, string $to) => $q->whereDate('check_in', '<=', $to))
            ->when($request->string('q')->toString(), function ($q, string $search): void {
                $q->where(function ($q) use ($search): void {
                    $q->where('reference', 'like', '%'.$search.'%')
                        ->orWhereHas('guest', fn ($g) => $g->where('full_name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate(min(100, max(1, $request->integer('per_page', 25))))
            ->withQueryString();

        return response()->json($this->paginated($bookings, fn (Booking $booking) => array_merge($this->bookingData($booking), [
            'payments' => $booking->payments->map(fn ($payment) => [
                'reference' => $payment->reference,
                'gateway_reference' => $payment->maskedGatewayReference(),
                'provider' => $payment->provider?->value,
                'status' => $payment->status?->value,
                'amount' => (float) $payment->amount,
                'fee' => (float) $payment->fee,
                'currency' => $payment->currency,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ])->values()->all(),
        ])));
    }

    /**
     * Upsert a booking by reference — the push half of offline→online sync.
     * Used when a walk-in booking is created on the offline/local copy so
     * the room shows as taken for online guests. Stale payloads (older
     * updated_at than the stored record) are ignored, and overlapping
     * bookings for the same room are rejected.
     */
    public function storeBooking(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:50'],
            'room_number' => ['required', 'string', 'max:20'],
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'status' => ['sometimes', Rule::enum(BookingStatus::class)],
            'source' => ['sometimes', Rule::enum(BookingSource::class)],
            'subtotal' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'service_charge' => ['nullable', 'numeric', 'min:0'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'deposit_paid' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'updated_at' => ['nullable', 'date'],
            'guest' => ['nullable', 'array'],
            'guest.name' => ['nullable', 'string', 'max:150'],
            'guest.email' => ['nullable', 'string', 'max:120'],
            'guest.phone' => ['nullable', 'string', 'max:30'],
            'guest.address' => ['nullable', 'string', 'max:255'],
            'guest.nationality' => ['nullable', 'string', 'max:80'],
            'payments' => ['nullable', 'array'],
            'payments.*.reference' => ['required_with:payments', 'string', 'max:60'],
            'payments.*.provider' => ['nullable', 'string', 'max:30'],
            'payments.*.status' => ['nullable', 'string', 'max:30'],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.fee' => ['nullable', 'numeric', 'min:0'],
            'payments.*.currency' => ['nullable', 'string', 'size:3'],
            'payments.*.gateway_reference' => ['nullable', 'string', 'max:120'],
            'payments.*.paid_at' => ['nullable', 'date'],
        ]);

        $room = Room::query()->where('number', $data['room_number'])->first();

        if ($room === null) {
            throw ValidationException::withMessages([
                'room_number' => "Room {$data['room_number']} does not exist on this hotel. Create the room online first, then push again.",
            ]);
        }

        $booking = Booking::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('reference', $data['reference'])
            ->first();

        if ($booking !== null && ! empty($data['updated_at']) && $booking->updated_at !== null
            && Carbon::parse($data['updated_at'])->lt($booking->updated_at)) {
            return response()->json(['data' => $this->bookingData($booking->loadMissing(['room.roomType', 'guest', 'user']))]);
        }

        $status = BookingStatus::tryFrom($data['status'] ?? '') ?? BookingStatus::Pending;
        $checkIn = Carbon::parse($data['check_in'])->startOfDay();
        $checkOut = Carbon::parse($data['check_out'])->startOfDay();

        $blocking = config('hotel.booking.blocking_statuses', ['pending', 'confirmed', 'checked_in']);

        if (in_array($status->value, $blocking, true)) {
            $conflict = Booking::query()
                ->where('room_id', $room->id)
                ->when($booking !== null, fn ($q) => $q->whereKeyNot($booking->id))
                ->whereIn('status', $blocking)
                ->where('check_in', '<', $checkOut)
                ->where('check_out', '>', $checkIn)
                ->exists();

            if ($conflict) {
                throw ValidationException::withMessages([
                    'room_number' => "Room {$data['room_number']} is already booked for part of these dates. Choose another room or dates.",
                ]);
            }
        }

        $guest = $this->resolveGuestForPush($hotel, $data['guest'] ?? []);

        $attributes = [
            'guest_id' => $guest?->id,
            'user_id' => null,
            'room_id' => $room->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => $data['adults'],
            'children' => $data['children'] ?? 0,
            'subtotal' => $data['subtotal'] ?? $booking?->subtotal ?? 0,
            'discount' => $data['discount'] ?? $booking?->discount ?? 0,
            'promo_code' => $data['promo_code'] ?? null,
            'tax' => $data['tax'] ?? $booking?->tax ?? 0,
            'service_charge' => $data['service_charge'] ?? $booking?->service_charge ?? 0,
            'total' => $data['total'] ?? $booking?->total ?? 0,
            'deposit_paid' => $data['deposit_paid'] ?? $booking?->deposit_paid ?? 0,
            'status' => $status,
            'source' => BookingSource::tryFrom($data['source'] ?? '') ?? BookingSource::WalkIn,
            'notes' => $data['notes'] ?? null,
        ];

        $created = $booking === null;

        if ($created) {
            $booking = Booking::create(['team_id' => $hotel->id, 'reference' => $data['reference'], ...$attributes]);
        } else {
            $booking->forceFill($attributes)->save();
        }

        foreach ($data['payments'] ?? [] as $paymentData) {
            if (empty($paymentData['reference'])) {
                continue;
            }

            Payment::withoutHotelScope()->updateOrCreate(
                ['team_id' => $hotel->id, 'reference' => $paymentData['reference']],
                [
                    'payable_type' => $booking->getMorphClass(),
                    'payable_id' => $booking->id,
                    'provider' => PaymentProvider::tryFrom($paymentData['provider'] ?? '') ?? PaymentProvider::Other,
                    'gateway_reference' => $paymentData['gateway_reference'] ?? null,
                    'amount' => $paymentData['amount'] ?? 0,
                    'fee' => $paymentData['fee'] ?? 0,
                    'currency' => $paymentData['currency'] ?? $hotel->currency,
                    'status' => PaymentStatus::tryFrom($paymentData['status'] ?? '') ?? PaymentStatus::Pending,
                    'channel' => 'online',
                    'paid_at' => $paymentData['paid_at'] ?? null,
                ],
            );
        }

        return response()->json([
            'data' => $this->bookingData($booking->loadMissing(['room.roomType', 'guest', 'user'])),
        ], $created ? 201 : 200);
    }

    /**
     * Upsert an order by number — the push half of offline→online sync for
     * POS tickets, so a status changed on the offline copy (e.g. marked
     * ready in POS) is what the online kitchen board shows. Stale payloads
     * (older updated_at than the stored record) are ignored. Menu items
     * are matched by name; unknown items are skipped.
     */
    public function storeOrder(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $data = $request->validate([
            'order_number' => ['required', 'string', 'max:30'],
            'status' => ['sometimes', Rule::enum(OrderStatus::class)],
            'type' => ['sometimes', Rule::enum(OrderType::class)],
            'channel' => ['sometimes', Rule::enum(OrderChannel::class)],
            'table' => ['nullable', 'string', 'max:50'],
            'booking_reference' => ['nullable', 'string', 'max:40'],
            'subtotal' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'service_charge' => ['nullable', 'numeric', 'min:0'],
            'tip' => ['nullable', 'numeric', 'min:0'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'updated_at' => ['nullable', 'date'],
            'guest' => ['nullable', 'array'],
            'guest.name' => ['nullable', 'string', 'max:150'],
            'guest.email' => ['nullable', 'string', 'max:120'],
            'guest.phone' => ['nullable', 'string', 'max:30'],
            'guest.address' => ['nullable', 'string', 'max:255'],
            'guest.nationality' => ['nullable', 'string', 'max:80'],
            'items' => ['nullable', 'array'],
            'items.*.name' => ['required_with:items', 'string', 'max:150'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'payments' => ['nullable', 'array'],
            'payments.*.reference' => ['required_with:payments', 'string', 'max:60'],
            'payments.*.provider' => ['nullable', 'string', 'max:30'],
            'payments.*.status' => ['nullable', 'string', 'max:30'],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.fee' => ['nullable', 'numeric', 'min:0'],
            'payments.*.currency' => ['nullable', 'string', 'size:3'],
            'payments.*.gateway_reference' => ['nullable', 'string', 'max:120'],
            'payments.*.paid_at' => ['nullable', 'date'],
            'offline_payments' => ['nullable', 'array'],
            'offline_payments.*.reference' => ['required_with:offline_payments', 'string', 'max:60'],
            'offline_payments.*.method' => ['nullable', 'string', 'max:30'],
            'offline_payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'offline_payments.*.paid_at' => ['nullable', 'date'],
        ]);

        $order = Order::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('order_number', $data['order_number'])
            ->first();

        if ($order !== null && ! empty($data['updated_at']) && $order->updated_at !== null
            && Carbon::parse($data['updated_at'])->lt($order->updated_at)) {
            return response()->json(['data' => $this->orderData($order->loadMissing(['items.menuItem', 'table', 'guest', 'user']))]);
        }

        $guest = $this->resolveGuestForPush($hotel, $data['guest'] ?? []);

        $table = ! empty($data['table'])
            ? RestaurantTable::query()->where('name', $data['table'])->first()
            : null;

        $booking = ! empty($data['booking_reference'])
            ? Booking::query()->where('reference', $data['booking_reference'])->first()
            : null;

        $attributes = [
            'guest_id' => $guest?->id ?? $order?->guest_id,
            'customer_id' => null,
            'user_id' => $order?->user_id,
            'booking_id' => $booking?->id ?? $order?->booking_id,
            'restaurant_table_id' => $table?->id ?? $order?->restaurant_table_id,
            'type' => OrderType::tryFrom($data['type'] ?? '') ?? $order?->type ?? OrderType::Takeaway,
            'channel' => OrderChannel::tryFrom($data['channel'] ?? '') ?? $order?->channel ?? OrderChannel::Pos,
            'status' => OrderStatus::tryFrom($data['status'] ?? '') ?? $order?->status ?? OrderStatus::Pending,
            'subtotal' => $data['subtotal'] ?? $order?->subtotal ?? 0,
            'discount' => $data['discount'] ?? $order?->discount ?? 0,
            'tax' => $data['tax'] ?? $order?->tax ?? 0,
            'service_charge' => $data['service_charge'] ?? $order?->service_charge ?? 0,
            'tip' => $data['tip'] ?? $order?->tip ?? 0,
            'total' => $data['total'] ?? $order?->total ?? 0,
            'notes' => $data['notes'] ?? null,
            'waiter_id' => $order?->waiter_id,
            'cashier_id' => $order?->cashier_id,
            'shift_id' => $order?->shift_id,
        ];

        $created = $order === null;

        if ($created) {
            $order = Order::create(['team_id' => $hotel->id, 'order_number' => $data['order_number'], ...$attributes]);
        } else {
            $order->forceFill($attributes)->save();
        }

        if (array_key_exists('items', $data)) {
            $order->items()->delete();

            foreach ($data['items'] ?? [] as $itemData) {
                $menuItem = MenuItem::query()
                    ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $itemData['name']))])
                    ->first();

                if ($menuItem === null) {
                    continue;
                }

                $order->items()->create([
                    'team_id' => $hotel->id,
                    'menu_item_id' => $menuItem->id,
                    'quantity' => $itemData['quantity'] ?? 1,
                    'unit_price' => $itemData['unit_price'] ?? $menuItem->price,
                    'notes' => $itemData['notes'] ?? null,
                ]);
            }
        }

        foreach ($data['payments'] ?? [] as $paymentData) {
            if (empty($paymentData['reference'])) {
                continue;
            }

            Payment::withoutHotelScope()->updateOrCreate(
                ['team_id' => $hotel->id, 'reference' => $paymentData['reference']],
                [
                    'payable_type' => $order->getMorphClass(),
                    'payable_id' => $order->id,
                    'provider' => PaymentProvider::tryFrom($paymentData['provider'] ?? '') ?? PaymentProvider::Other,
                    'gateway_reference' => $paymentData['gateway_reference'] ?? null,
                    'amount' => $paymentData['amount'] ?? 0,
                    'fee' => $paymentData['fee'] ?? 0,
                    'currency' => $paymentData['currency'] ?? $hotel->currency,
                    'status' => PaymentStatus::tryFrom($paymentData['status'] ?? '') ?? PaymentStatus::Pending,
                    'channel' => 'online',
                    'paid_at' => $paymentData['paid_at'] ?? null,
                ],
            );
        }

        foreach ($data['offline_payments'] ?? [] as $paymentData) {
            if (empty($paymentData['reference'])) {
                continue;
            }

            OrderPayment::withoutHotelScope()->updateOrCreate(
                ['team_id' => $hotel->id, 'reference' => $paymentData['reference']],
                [
                    'order_id' => $order->id,
                    'method' => $paymentData['method'] ?? 'cash',
                    'amount' => $paymentData['amount'] ?? 0,
                    'received_by' => null,
                    'paid_at' => $paymentData['paid_at'] ?? null,
                ],
            );
        }

        return response()->json([
            'data' => $this->orderData($order->loadMissing(['items.menuItem', 'table', 'guest', 'user'])),
        ], $created ? 201 : 200);
    }

    public function rates(): JsonResponse
    {
        $this->hotel();

        return response()->json([
            'data' => RoomRateOverride::query()
                ->with('roomType')
                ->orderBy('starts_on')
                ->get()
                ->map(fn (RoomRateOverride $rate) => [
                    'id' => $rate->id,
                    'room_type_slug' => $rate->roomType?->slug,
                    'starts_on' => $rate->starts_on?->toDateString(),
                    'ends_on' => $rate->ends_on?->toDateString(),
                    'nightly_rate' => (float) $rate->nightly_rate,
                    'label' => $rate->label,
                    'updated_at' => $rate->updated_at?->toIso8601String(),
                ])->values()->all(),
        ]);
    }

    /**
     * Upsert a room type by slug (offline→online catalog push).
     */
    public function storeRoomType(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $data = $request->validate([
            'slug' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'base_price' => ['nullable', 'numeric', 'min:0'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'bed_type' => ['nullable', 'string', 'max:60'],
            'size' => ['nullable', 'numeric', 'min:0'],
            'amenities' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'updated_at' => ['nullable', 'date'],
        ]);

        $type = RoomType::query()->where('slug', $data['slug'])->first();

        if ($type !== null && $this->isStale($data, $type)) {
            return response()->json(['data' => array_merge($this->roomTypeData($type->loadMissing('images')), ['is_active' => $type->is_active])]);
        }

        $attributes = [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'base_price' => $data['base_price'] ?? $type?->base_price ?? 0,
            'capacity' => $data['capacity'] ?? $type?->capacity ?? 1,
            'bed_type' => $data['bed_type'] ?? null,
            'size' => $data['size'] ?? null,
            'amenities' => $data['amenities'] ?? [],
            'is_active' => $data['is_active'] ?? true,
        ];

        $created = $type === null;

        if ($created) {
            $type = RoomType::create(['team_id' => $hotel->id, 'slug' => $data['slug'], ...$attributes]);
        } else {
            $type->forceFill($attributes)->save();
        }

        return response()->json([
            'data' => array_merge($this->roomTypeData($type->loadMissing('images')), ['is_active' => $type->is_active]),
        ], $created ? 201 : 200);
    }

    /**
     * Upsert a room by number (offline→online catalog push).
     */
    public function storeRoom(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $data = $request->validate([
            'number' => ['required', 'string', 'max:20'],
            'room_type_slug' => ['required', 'string', 'max:80'],
            'floor' => ['nullable', 'string', 'max:60'],
            'status' => ['sometimes', Rule::enum(RoomStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'updated_at' => ['nullable', 'date'],
        ]);

        $type = RoomType::query()->where('slug', $data['room_type_slug'])->first();

        if ($type === null) {
            throw ValidationException::withMessages([
                'room_type_slug' => "Room type {$data['room_type_slug']} does not exist online. Push the room type first.",
            ]);
        }

        $room = Room::query()->where('number', $data['number'])->first();

        if ($room !== null && $this->isStale($data, $room)) {
            return response()->json(['data' => $this->roomData($room)]);
        }

        $attributes = [
            'room_type_id' => $type->id,
            'floor' => $data['floor'] ?? null,
            'status' => RoomStatus::tryFrom($data['status'] ?? '') ?? $room?->status ?? RoomStatus::Available,
            'notes' => $data['notes'] ?? null,
        ];

        $created = $room === null;

        if ($created) {
            $room = Room::create(['team_id' => $hotel->id, 'number' => $data['number'], ...$attributes]);
        } else {
            $room->forceFill($attributes)->save();
        }

        return response()->json(['data' => $this->roomData($room)], $created ? 201 : 200);
    }

    /**
     * Upsert a seasonal rate override by room type + start date.
     */
    public function storeRate(Request $request): JsonResponse
    {
        $hotel = $this->hotel();

        $data = $request->validate([
            'room_type_slug' => ['required', 'string', 'max:80'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'nightly_rate' => ['required', 'numeric', 'min:0'],
            'label' => ['nullable', 'string', 'max:100'],
            'updated_at' => ['nullable', 'date'],
        ]);

        $type = RoomType::query()->where('slug', $data['room_type_slug'])->first();

        if ($type === null) {
            throw ValidationException::withMessages([
                'room_type_slug' => "Room type {$data['room_type_slug']} does not exist online. Push the room type first.",
            ]);
        }

        $rate = RoomRateOverride::query()
            ->where('room_type_id', $type->id)
            ->whereDate('starts_on', $data['starts_on'])
            ->first();

        if ($rate !== null && $this->isStale($data, $rate)) {
            return response()->json(['data' => $this->rateData($rate)]);
        }

        $attributes = [
            'ends_on' => $data['ends_on'],
            'nightly_rate' => $data['nightly_rate'],
            'label' => $data['label'] ?? null,
        ];

        $created = $rate === null;

        if ($created) {
            $rate = RoomRateOverride::create([
                'team_id' => $hotel->id,
                'room_type_id' => $type->id,
                'starts_on' => $data['starts_on'],
                ...$attributes,
            ]);
        } else {
            $rate->forceFill($attributes)->save();
        }

        return response()->json(['data' => $this->rateData($rate)], $created ? 201 : 200);
    }

    /** @param  array<string, mixed>  $data */
    private function isStale(array $data, Booking|Order|Room|RoomRateOverride|RoomType $model): bool
    {
        return ! empty($data['updated_at']) && $model->updated_at !== null
            && Carbon::parse($data['updated_at'])->lt($model->updated_at);
    }

    /** @return array<string, mixed> */
    private function roomData(Room $room): array
    {
        return [
            'id' => $room->id,
            'number' => $room->number,
            'floor' => $room->floor,
            'status' => $room->status->value,
            'room_type_slug' => $room->roomType?->slug,
        ];
    }

    /** @return array<string, mixed> */
    private function rateData(RoomRateOverride $rate): array
    {
        return [
            'id' => $rate->id,
            'room_type_slug' => $rate->roomType?->slug ?? $rate->room_type_id,
            'starts_on' => $rate->starts_on?->toDateString(),
            'ends_on' => $rate->ends_on?->toDateString(),
            'nightly_rate' => (float) $rate->nightly_rate,
            'label' => $rate->label,
            'updated_at' => $rate->updated_at?->toIso8601String(),
        ];
    }

    /** @param  array<string, mixed>  $guestData */
    private function resolveGuestForPush(Team $hotel, array $guestData): ?Guest
    {
        $email = $guestData['email'] ?? null;
        $phone = $guestData['phone'] ?? null;

        if (blank($email) && blank($phone)) {
            return null;
        }

        $query = Guest::query();
        if ($email) {
            $query->where('email', $email);
        } else {
            $query->where('phone', $phone);
        }

        $guest = $query->first();

        if ($guest !== null) {
            return $guest;
        }

        return Guest::create([
            'team_id' => $hotel->id,
            'full_name' => $guestData['name'] ?? 'Guest',
            'email' => $email,
            'phone' => $phone,
            'address' => $guestData['address'] ?? null,
            'nationality' => $guestData['nationality'] ?? null,
        ]);
    }

    public function orders(Request $request): JsonResponse
    {
        $this->hotel();

        $orders = Order::query()
            ->with(['items.menuItem', 'table', 'guest', 'user', 'onlinePayments', 'payments'])
            ->when($request->string('status')->toString(), fn ($q, string $status) => $q->where('status', $status))
            ->when($request->string('updated_since')->toString(), fn ($q, string $since) => $q->where('updated_at', '>=', $since))
            ->when($request->string('q')->toString(), function ($q, string $search): void {
                $q->where(function ($q) use ($search): void {
                    $q->where('order_number', 'like', '%'.$search.'%')
                        ->orWhereHas('guest', fn ($g) => $g->where('full_name', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate(min(100, max(1, $request->integer('per_page', 25))))
            ->withQueryString();

        return response()->json($this->paginated($orders, fn (Order $order) => array_merge($this->orderData($order), [
            'payments' => $order->onlinePayments->map(fn ($payment) => [
                'reference' => $payment->reference,
                'gateway_reference' => $payment->maskedGatewayReference(),
                'provider' => $payment->provider?->value,
                'status' => $payment->status?->value,
                'amount' => (float) $payment->amount,
                'fee' => (float) $payment->fee,
                'currency' => $payment->currency,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ])->values()->all(),
        ])));
    }

    public function rooms(): JsonResponse
    {
        $this->hotel();

        return response()->json([
            'data' => RoomType::query()
                ->with(['rooms', 'images'])
                ->orderBy('name')
                ->get()
                ->map(fn (RoomType $type) => array_merge($this->roomTypeData($type), [
                    'is_active' => $type->is_active,
                    'rooms' => $type->rooms->map(fn (Room $room) => [
                        'id' => $room->id,
                        'number' => $room->number,
                        'floor' => $room->floor,
                        'status' => $room->status->value,
                    ])->values()->all(),
                ]))->values()->all(),
        ]);
    }

    public function menu(): JsonResponse
    {
        $this->hotel();

        return response()->json([
            'data' => MenuItem::query()
                ->with('category')
                ->orderBy('name')
                ->get()
                ->map(fn (MenuItem $item) => array_merge($this->menuItemData($item), [
                    'category' => $item->category?->name,
                    'barcode' => $item->barcode,
                ]))->values()->all(),
        ]);
    }

    public function summary(): JsonResponse
    {
        $hotel = $this->hotel();
        $today = now()->toDateString();

        return response()->json([
            'data' => [
                'hotel' => $this->hotelData($hotel),
                'arrivals_today' => Booking::query()
                    ->whereDate('check_in', $today)
                    ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value])
                    ->count(),
                'departures_today' => Booking::query()
                    ->whereDate('check_out', $today)
                    ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value])
                    ->count(),
                'due_checkouts' => Booking::query()
                    ->where('status', BookingStatus::CheckedIn->value)
                    ->whereDate('check_out', '<=', $today)
                    ->count(),
                'overdue_checkouts' => Booking::query()
                    ->where('status', BookingStatus::CheckedIn->value)
                    ->whereDate('check_out', '<', $today)
                    ->count(),
                'in_house' => Booking::query()->where('status', BookingStatus::CheckedIn->value)->count(),
                'pending_bookings' => Booking::query()->where('status', BookingStatus::Pending->value)->count(),
                'pending_orders' => Order::query()
                    ->whereIn('status', ['pending', 'preparing', 'ready'])
                    ->count(),
                'occupancy' => [
                    'occupied' => Room::query()->where('status', 'occupied')->count(),
                    'available' => Room::query()->where('status', 'available')->count(),
                    'cleaning' => Room::query()->where('status', 'cleaning')->count(),
                    'total' => Room::query()->count(),
                ],
                'revenue_today' => round((float) Payment::query()
                    ->whereDate('paid_at', $today)
                    ->whereIn('status', [PaymentStatus::Successful->value, PaymentStatus::PartiallyRefunded->value])
                    ->sum('amount'), 2),
            ],
        ]);
    }

    /** @param  callable(mixed): array<string, mixed>  $transform */
    private function paginated($paginator, callable $transform): array
    {
        return [
            'data' => collect($paginator->items())->map($transform)->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
