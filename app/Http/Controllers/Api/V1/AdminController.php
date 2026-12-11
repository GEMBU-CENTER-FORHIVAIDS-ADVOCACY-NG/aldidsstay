<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Api\V1\Concerns\ResolvesApiHotel;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin-side read endpoints, authenticated per hotel with X-Api-Key.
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
