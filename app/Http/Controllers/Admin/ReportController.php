<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(string $currentTeam, Request $request): Response
    {
        Gate::authorize('viewReports', currentHotel());

        $days = in_array($request->integer('days'), [7, 30, 90], true) ? $request->integer('days') : 7;
        $since = now()->subDays($days - 1)->startOfDay();
        $dates = collect(range(0, $days - 1))
            ->map(fn (int $offset) => $since->copy()->addDays($offset)->toDateString());

        $successfulPayments = fn ($query) => $query
            ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded]);

        $series = $dates->map(function (string $date) use ($successfulPayments): array {
            $online = (float) Payment::query()
                ->whereDate('paid_at', $date)
                ->where($successfulPayments)
                ->sum('amount');
            $offline = (float) OrderPayment::query()
                ->whereDate('paid_at', $date)
                ->sum('amount');

            return [
                'date' => $date,
                'revenue' => round($online + $offline, 2),
                'orders' => Order::query()
                    ->whereDate('created_at', $date)
                    ->whereNotIn('status', [OrderStatus::Cancelled->value])
                    ->count(),
            ];
        })->values()->all();

        $roomsTotal = Room::query()->count();
        $roomsOccupied = Room::query()->where('status', RoomStatus::Occupied)->count();

        $bookingsByStatus = collect(BookingStatus::cases())->map(fn (BookingStatus $status) => [
            'status' => $status->label(),
            'count' => Booking::query()->where('status', $status)->count(),
        ])->values()->all();

        $onlineByMethod = Payment::query()
            ->where('paid_at', '>=', $since)
            ->where($successfulPayments)
            ->selectRaw('provider, SUM(amount) as total')
            ->groupBy('provider')
            ->pluck('total', 'provider');
        $offlineByMethod = OrderPayment::query()
            ->where('paid_at', '>=', $since)
            ->selectRaw('method, SUM(amount) as total')
            ->groupBy('method')
            ->pluck('total', 'method');

        $salesByMethod = collect(PaymentProvider::cases())
            ->map(function (PaymentProvider $provider) use ($onlineByMethod, $offlineByMethod): array {
                $online = (float) $onlineByMethod->get($provider->value, 0);
                $offline = $provider->isOnline() ? 0 : (float) $offlineByMethod->get($provider->value, 0);

                return [
                    'method' => $provider->label(),
                    'total' => round($online + $offline, 2),
                ];
            })
            ->filter(fn (array $row) => $row['total'] > 0)
            ->values()
            ->all();

        $roomCharges = (float) $offlineByMethod->get('room', 0);

        $salesByHour = collect(range(0, 23))->map(function (int $hour): array {
            $online = (float) Payment::query()
                ->whereDate('paid_at', today())
                ->whereRaw('HOUR(paid_at) = ?', [$hour])
                ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
                ->sum('amount');
            $offline = (float) OrderPayment::query()
                ->whereDate('paid_at', today())
                ->whereRaw('HOUR(paid_at) = ?', [$hour])
                ->sum('amount');

            return ['hour' => sprintf('%02:00', $hour), 'total' => round($online + $offline, 2)];
        })->values()->all();

        $topMenuItems = MenuItem::query()
            ->join('order_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.created_at', '>=', $since)
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value])
            ->selectRaw('menu_items.name, SUM(order_items.quantity) as qty, SUM(order_items.quantity * order_items.unit_price) as total')
            ->groupBy('menu_items.id', 'menu_items.name')
            ->orderByDesc('qty')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'qty' => (int) $row->qty,
                'total' => (float) $row->total,
            ])->values()->all();

        $openShift = PosShift::query()->whereNull('closed_at')->latest('opened_at')->first();

        return Inertia::render('admin/reports/index', [
            'days' => $days,
            'metrics' => [
                'revenue' => round(array_sum(array_column($series, 'revenue')), 2),
                'occupancyPercent' => $roomsTotal > 0 ? round(($roomsOccupied / $roomsTotal) * 100, 1) : 0,
                'bookings' => Booking::query()->count(),
                'orders' => Order::query()->where('created_at', '>=', $since)->count(),
                'roomCharges' => $roomCharges,
                'openShiftId' => $openShift?->id,
            ],
            'series' => $series,
            'bookingsByStatus' => $bookingsByStatus,
            'salesByMethod' => $salesByMethod,
            'salesByHour' => $salesByHour,
            'topMenuItems' => $topMenuItems,
        ]);
    }
}
