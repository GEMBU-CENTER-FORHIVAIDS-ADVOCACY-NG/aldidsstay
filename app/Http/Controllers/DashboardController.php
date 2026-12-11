<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Enums\TeamPermission;
use App\Models\Booking;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\Room;
use App\Models\TeamInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Staff without report access land on the screen their role owns
     * (POS for order-takers, kitchen board for kitchen) instead of a 403.
     */
    private function dashboardGuard(Request $request): ?RedirectResponse
    {
        $user = $request->user();
        $hotel = currentHotel();

        if ($user === null || $hotel === null || $user->isSuperAdmin()) {
            return null;
        }

        if ($user->hasHotelPermission(TeamPermission::ViewReports, $hotel)) {
            return null;
        }

        if ($user->hasHotelPermission(TeamPermission::TakeOrders, $hotel)) {
            return redirect()->route('admin.pos.index', $hotel->slug);
        }

        if ($user->hasHotelPermission(TeamPermission::PrepareOrders, $hotel)) {
            return redirect()->route('admin.pos.kitchen', $hotel->slug);
        }

        if ($user->hasHotelPermission(TeamPermission::ManageHousekeeping, $hotel)) {
            return redirect()->route('admin.housekeeping.index', $hotel->slug);
        }

        abort(403);
    }

    public function __invoke(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->dashboardGuard($request)) {
            return $redirect;
        }
        $now = now();
        $today = $now->toDateString();
        $todayStart = $now->copy()->startOfDay();
        $weekStart = $todayStart->copy()->subDays(6);
        $monthStart = $now->copy()->startOfMonth()->startOfDay();
        $bookingType = (new Booking)->getMorphClass();

        $pendingInvitations = $this->pendingInvitations($request);

        $roomsTotal = Room::query()->count();
        $roomsOccupied = Room::query()->where('status', RoomStatus::Occupied)->count();
        $paidRevenueBetween = fn ($from, $to): float => (float) Payment::query()
            ->where('payable_type', $bookingType)
            ->whereBetween('paid_at', [$from, $to])
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->sum('amount');

        $todayCheckIns = Booking::query()
            ->whereDate('check_in', $today)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn])
            ->count();
        $todayCheckOuts = Booking::query()
            ->whereDate('check_out', $today)
            ->whereIn('status', [BookingStatus::CheckedIn, BookingStatus::CheckedOut])
            ->count();
        $revenueToday = $paidRevenueBetween($todayStart, $now);
        $revenueThisWeek = $paidRevenueBetween($weekStart, $now);
        $revenueThisMonth = $paidRevenueBetween($monthStart, $now);

        $revenueByDay = Payment::query()
            ->where('payable_type', $bookingType)
            ->whereBetween('paid_at', [$weekStart, $now])
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->selectRaw('DATE(paid_at) as date, SUM(amount) as revenue')
            ->groupByRaw('DATE(paid_at)')
            ->pluck('revenue', 'date')
            ->map(fn ($amount) => (float) $amount);

        $revenueTrend = collect(range(0, 6))
            ->map(function (int $daysAgo) use ($weekStart, $revenueByDay) {
                $date = $weekStart->copy()->addDays($daysAgo)->toDateString();

                return [
                    'date' => $date,
                    'revenue' => round((float) ($revenueByDay[$date] ?? 0), 2),
                ];
            })
            ->values()
            ->all();

        $activeBookingsBetween = fn ($from, $to): int => Booking::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->count();

        $bookingsThisWeek = $activeBookingsBetween($weekStart, $now);
        $bookingsThisMonth = $activeBookingsBetween($monthStart, $now);
        $pendingBookings = Booking::query()
            ->where('status', BookingStatus::Pending)
            ->count();

        $bookingsByStatus = Booking::query()
            ->whereBetween('created_at', [$weekStart, $now])
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $bookingStatusBreakdown = collect(BookingStatus::cases())
            ->map(fn (BookingStatus $status) => [
                'status' => $status->value,
                'label' => $status->label(),
                'count' => (int) ($bookingsByStatus[$status->value] ?? 0),
            ])
            ->values()
            ->all();

        $pendingOrders = Order::query()
            ->whereIn('status', [
                OrderStatus::Pending,
                OrderStatus::Preparing,
                OrderStatus::Ready,
            ])
            ->count();
        $dueCheckoutsTotal = Booking::query()
            ->where('status', BookingStatus::CheckedIn)
            ->whereDate('check_out', '<=', $today)
            ->count();
        $overdueCheckouts = Booking::query()
            ->where('status', BookingStatus::CheckedIn)
            ->whereDate('check_out', '<', $today)
            ->count();
        $dueCheckouts = Booking::query()
            ->with(['room.roomType', 'guest', 'user'])
            ->where('status', BookingStatus::CheckedIn)
            ->whereDate('check_out', '<=', $today)
            ->orderBy('check_out')
            ->orderBy('id')
            ->limit(8)
            ->get()
            ->map(fn (Booking $booking) => [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'guestName' => $booking->guest?->full_name ?? $booking->user?->name ?? 'Guest',
                'room' => $booking->room?->number,
                'roomType' => $booking->room?->roomType?->name,
                'checkOut' => $booking->check_out?->toDateString(),
                'isOverdue' => $booking->check_out !== null && $booking->check_out->toDateString() < $today,
                'outstanding' => $booking->outstandingAmount(),
            ])
            ->values()
            ->all();

        $upcomingReservations = Booking::query()
            ->with(['room.roomType', 'guest', 'user'])
            ->whereDate('check_in', '>=', $today)
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed])
            ->orderBy('check_in')
            ->limit(8)
            ->get()
            ->map(fn (Booking $booking) => [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'guestName' => $booking->guest?->full_name ?? $booking->user?->name ?? 'Guest',
                'room' => $booking->room?->number,
                'checkIn' => $booking->check_in?->toDateString(),
                'statusLabel' => $booking->status->label(),
            ])
            ->values()
            ->all();

        return Inertia::render('dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'metrics' => [
                'todayCheckIns' => $todayCheckIns,
                'todayCheckOuts' => $todayCheckOuts,
                'dueCheckouts' => $dueCheckoutsTotal,
                'overdueCheckouts' => $overdueCheckouts,
                'occupancyPercent' => $roomsTotal > 0 ? round(($roomsOccupied / $roomsTotal) * 100, 1) : 0,
                'revenueToday' => round($revenueToday, 2),
                'revenueThisWeek' => round($revenueThisWeek, 2),
                'revenueThisMonth' => round($revenueThisMonth, 2),
                'bookingsThisWeek' => $bookingsThisWeek,
                'bookingsThisMonth' => $bookingsThisMonth,
                'pendingBookings' => $pendingBookings,
                'pendingOrders' => $pendingOrders,
                'roomsOccupied' => $roomsOccupied,
                'roomsTotal' => $roomsTotal,
            ],
            'revenueTrend' => $revenueTrend,
            'bookingStatusBreakdown' => $bookingStatusBreakdown,
            'upcomingReservations' => $upcomingReservations,
            'dueCheckouts' => $dueCheckouts,
        ]);
    }

    public function restaurant(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->dashboardGuard($request)) {
            return $redirect;
        }
        $now = now();
        $today = $now->toDateString();
        $orderType = (new Order)->getMorphClass();
        $todayStart = $now->copy()->startOfDay();
        $weekStart = $todayStart->copy()->subDays(6);
        $monthStart = $now->copy()->startOfMonth()->startOfDay();
        $openStatuses = [
            OrderStatus::Pending,
            OrderStatus::Preparing,
            OrderStatus::Ready,
        ];

        $pendingInvitations = $this->pendingInvitations($request);

        $paidRevenueBetween = fn ($from, $to): float => (float) Payment::query()
            ->where('payable_type', $orderType)
            ->whereBetween('paid_at', [$from, $to])
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->sum('amount')
            + (float) OrderPayment::query()
                ->whereBetween('paid_at', [$from, $to])
                ->sum('amount');

        $revenueToday = $paidRevenueBetween($todayStart, $now);
        $revenueThisWeek = $paidRevenueBetween($weekStart, $now);
        $revenueThisMonth = $paidRevenueBetween($monthStart, $now);

        $onlineRevenueByDay = Payment::query()
            ->where('payable_type', $orderType)
            ->whereBetween('paid_at', [$weekStart, $now])
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
            ->selectRaw('DATE(paid_at) as date, SUM(amount) as revenue')
            ->groupByRaw('DATE(paid_at)')
            ->pluck('revenue', 'date')
            ->map(fn ($amount) => (float) $amount);

        $offlineRevenueByDay = OrderPayment::query()
            ->whereBetween('paid_at', [$weekStart, $now])
            ->selectRaw('DATE(paid_at) as date, SUM(amount) as revenue')
            ->groupByRaw('DATE(paid_at)')
            ->pluck('revenue', 'date');

        foreach ($offlineRevenueByDay as $date => $amount) {
            $onlineRevenueByDay[$date] = ($onlineRevenueByDay[$date] ?? 0) + (float) $amount;
        }

        $revenueTrend = collect(range(0, 6))
            ->map(function (int $daysAgo) use ($weekStart, $onlineRevenueByDay) {
                $date = $weekStart->copy()->addDays($daysAgo)->toDateString();

                return [
                    'date' => $date,
                    'revenue' => round((float) ($onlineRevenueByDay[$date] ?? 0), 2),
                ];
            })
            ->values()
            ->all();

        $ordersThisWeek = Order::query()
            ->whereBetween('created_at', [$weekStart, $now])
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->count();

        $ordersThisMonth = Order::query()
            ->whereBetween('created_at', [$monthStart, $now])
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->count();

        $ordersByStatus = Order::query()
            ->whereBetween('created_at', [$weekStart, $now])
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $orderStatusBreakdown = collect(OrderStatus::cases())
            ->map(fn (OrderStatus $status) => [
                'status' => $status->value,
                'label' => $status->label(),
                'count' => (int) ($ordersByStatus[$status->value] ?? 0),
            ])
            ->values()
            ->all();

        $ordersToday = Order::query()
            ->whereDate('created_at', $today)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->count();

        $orderValueToday = (float) Order::query()
            ->whereDate('created_at', $today)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->sum('total');

        $servedToday = Order::query()
            ->whereDate('created_at', $today)
            ->whereIn('status', [OrderStatus::Served->value, OrderStatus::Delivered->value])
            ->count();

        $pendingOrders = Order::query()
            ->whereIn('status', array_map(fn (OrderStatus $status) => $status->value, $openStatuses))
            ->count();

        $activeTables = Order::query()
            ->whereIn('status', array_map(fn (OrderStatus $status) => $status->value, $openStatuses))
            ->whereNotNull('restaurant_table_id')
            ->distinct()
            ->count('restaurant_table_id');

        $recentOrders = Order::query()
            ->with(['guest', 'user', 'table'])
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'orderNumber' => $order->order_number,
                'customerName' => $order->guest?->full_name ?? $order->user?->name ?? 'Walk-in customer',
                'table' => $order->table?->name,
                'typeLabel' => $order->type->label(),
                'total' => (float) $order->total,
                'statusLabel' => $order->status->label(),
                'createdAt' => $order->created_at?->toDateTimeString(),
            ])
            ->values()
            ->all();

        $topItems = MenuItem::query()
            ->join('order_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereDate('orders.created_at', $today)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->selectRaw('menu_items.name as name, SUM(order_items.quantity) as qty, SUM(order_items.quantity * order_items.unit_price) as total')
            ->groupBy('menu_items.id', 'menu_items.name')
            ->orderByDesc('qty')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'qty' => (int) $row->qty,
                'total' => round((float) $row->total, 2),
            ])
            ->values()
            ->all();

        return Inertia::render('restaurant-dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'metrics' => [
                'revenueToday' => round($revenueToday, 2),
                'revenueThisWeek' => round($revenueThisWeek, 2),
                'revenueThisMonth' => round($revenueThisMonth, 2),
                'ordersToday' => $ordersToday,
                'ordersThisWeek' => $ordersThisWeek,
                'ordersThisMonth' => $ordersThisMonth,
                'servedToday' => $servedToday,
                'pendingOrders' => $pendingOrders,
                'activeTables' => $activeTables,
                'averageOrder' => $ordersToday > 0 ? round($orderValueToday / $ordersToday, 2) : 0,
            ],
            'revenueTrend' => $revenueTrend,
            'orderStatusBreakdown' => $orderStatusBreakdown,
            'recentOrders' => $recentOrders,
            'topItems' => $topItems,
        ]);
    }

    private function pendingInvitations(Request $request): Collection
    {
        $email = strtolower($request->user()->email);

        return TeamInvitation::query()
            ->with(['inviter', 'team'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('accepted_at')
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>=', now()))
            ->latest()
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviterName' => $invitation->inviter->name,
                'team' => [
                    'name' => $invitation->team->name,
                    'slug' => $invitation->team->slug,
                ],
            ]);
    }
}
