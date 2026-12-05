<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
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
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(string $currentTeam, Request $request): Response|StreamedResponse
    {
        Gate::authorize('viewReports', currentHotel());

        [$since, $until, $days, $from, $to] = $this->range($request);

        if ($request->boolean('export')) {
            return $this->exportCsv($since, $until, $days);
        }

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
            'count' => Booking::query()
                ->where('status', $status)
                ->whereBetween('created_at', [$since, $until])
                ->count(),
        ])->values()->all();

        $bookingsBySource = collect(BookingSource::cases())->map(fn (BookingSource $source) => [
            'source' => $source->label(),
            'count' => Booking::query()
                ->where('source', $source)
                ->whereBetween('created_at', [$since, $until])
                ->count(),
            'revenue' => round((float) Booking::query()
                ->where('source', $source)
                ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                ->whereBetween('created_at', [$since, $until])
                ->sum('total'), 2),
        ])->filter(fn (array $row) => $row['count'] > 0 || $row['revenue'] > 0)
            ->values()->all();

        $onlineByMethod = Payment::query()
            ->whereBetween('paid_at', [$since, $until])
            ->where($successfulPayments)
            ->selectRaw('provider, SUM(amount) as total')
            ->groupBy('provider')
            ->pluck('total', 'provider');
        $offlineByMethod = OrderPayment::query()
            ->whereBetween('paid_at', [$since, $until])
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

        $hourExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%H', paid_at) AS INTEGER)"
            : 'HOUR(paid_at)';

        $salesByHour = collect(range(0, 23))->map(function (int $hour) use ($hourExpr): array {
            $online = (float) Payment::query()
                ->whereDate('paid_at', today())
                ->whereRaw($hourExpr.' = ?', [$hour])
                ->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded])
                ->sum('amount');
            $offline = (float) OrderPayment::query()
                ->whereDate('paid_at', today())
                ->whereRaw($hourExpr.' = ?', [$hour])
                ->sum('amount');

            return ['hour' => sprintf('%02d:00', $hour), 'total' => round($online + $offline, 2)];
        })->values()->all();

        $topMenuItems = MenuItem::query()
            ->join('order_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.created_at', [$since, $until])
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value])
            ->selectRaw('menu_items.name, SUM(order_items.quantity) as qty, SUM(order_items.quantity * order_items.unit_price) as total')
            ->groupBy('menu_items.id', 'menu_items.name')
            ->orderByDesc('qty')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'qty' => (int) $row->qty,
                'total' => (float) $row->total,
            ])->values()->all();

        $restaurantSalesByCategory = Order::query()
            ->join('order_items', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('menu_categories', 'menu_categories.id', '=', 'menu_items.category_id')
            ->whereBetween('orders.created_at', [$since, $until])
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value])
            ->selectRaw('menu_categories.name as label, SUM(order_items.quantity * order_items.unit_price) as total')
            ->groupBy('menu_categories.id', 'menu_categories.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => $row->label, 'total' => round((float) $row->total, 2)])
            ->values()->all();

        $restaurantSalesByChannel = collect(OrderChannel::cases())->map(fn (OrderChannel $channel) => [
            'label' => $channel->label(),
            'total' => round((float) Order::query()
                ->where('channel', $channel)
                ->whereNotIn('status', [OrderStatus::Cancelled->value])
                ->whereBetween('created_at', [$since, $until])
                ->sum('total'), 2),
        ])->filter(fn (array $row) => $row['total'] > 0)->values()->all();

        $occupancySeries = $dates->map(function (string $date) use ($roomsTotal): array {
            $occupiedRooms = Booking::query()
                ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                ->where('check_in', '<=', $date)
                ->where('check_out', '>', $date)
                ->distinct('room_id')
                ->count('room_id');

            return [
                'date' => $date,
                'occupancy' => $roomsTotal > 0 ? round(($occupiedRooms / $roomsTotal) * 100, 1) : 0,
                'occupiedRooms' => $occupiedRooms,
            ];
        })->values()->all();

        $openShift = PosShift::query()->whereNull('closed_at')->latest('opened_at')->first();

        return Inertia::render('admin/reports/index', [
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'metrics' => [
                'revenue' => round(array_sum(array_column($series, 'revenue')), 2),
                'occupancyPercent' => $roomsTotal > 0 ? round(($roomsOccupied / $roomsTotal) * 100, 1) : 0,
                'bookings' => Booking::query()->whereBetween('created_at', [$since, $until])->count(),
                'orders' => Order::query()->whereBetween('created_at', [$since, $until])->whereNotIn('status', [OrderStatus::Cancelled->value])->count(),
                'roomCharges' => $roomCharges,
                'openShiftId' => $openShift?->id,
            ],
            'series' => $series,
            'occupancySeries' => $occupancySeries,
            'bookingsByStatus' => $bookingsByStatus,
            'bookingsBySource' => $bookingsBySource,
            'salesByMethod' => $salesByMethod,
            'salesByHour' => $salesByHour,
            'topMenuItems' => $topMenuItems,
            'restaurantSalesByCategory' => $restaurantSalesByCategory,
            'restaurantSalesByChannel' => $restaurantSalesByChannel,
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: int, 3: string, 4: string}
     */
    private function range(Request $request): array
    {
        $from = $request->date('from');
        $to = $request->date('to');

        if ($from && $to && $to->greaterThanOrEqualTo($from)) {
            $since = $from->copy()->startOfDay();
            $until = $to->copy()->endOfDay();
            $days = max(1, min(90, $since->diffInDays($until) + 1));
            $until = $since->copy()->addDays($days - 1)->endOfDay();

            return [$since, $until, $days, $since->toDateString(), $until->toDateString()];
        }

        $days = in_array($request->integer('days'), [7, 30, 90], true) ? $request->integer('days') : 7;
        $since = now()->subDays($days - 1)->startOfDay();
        $until = now()->endOfDay();

        return [$since, $until, $days, $since->toDateString(), $until->toDateString()];
    }

    private function exportCsv(Carbon|CarbonInterface $since, Carbon|CarbonInterface $until, int $days): StreamedResponse
    {
        $filename = sprintf('hotel-report-%s-to-%s.csv', $since->toDateString(), $until->toDateString());

        return response()->streamDownload(function () use ($since, $until, $days): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['Hotel Report']);
            fputcsv($out, ['Period', $since->toDateString(), $until->toDateString(), $days.' days']);
            fputcsv($out, []);

            fputcsv($out, ['Daily revenue']);
            fputcsv($out, ['Date', 'Revenue', 'Orders']);
            $successful = fn ($query) => $query->whereIn('status', [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded]);
            foreach (range(0, $days - 1) as $offset) {
                $date = $since->copy()->addDays($offset)->toDateString();
                $online = (float) Payment::query()->whereDate('paid_at', $date)->where($successful)->sum('amount');
                $offline = (float) OrderPayment::query()->whereDate('paid_at', $date)->sum('amount');
                $orders = Order::query()->whereDate('created_at', $date)->whereNotIn('status', [OrderStatus::Cancelled->value])->count();
                fputcsv($out, [$date, round($online + $offline, 2), $orders]);
            }

            fputcsv($out, []);
            fputcsv($out, ['Bookings by source']);
            fputcsv($out, ['Source', 'Count', 'Revenue']);
            foreach (BookingSource::cases() as $source) {
                $count = Booking::query()->where('source', $source)->whereBetween('created_at', [$since, $until])->count();
                $revenue = (float) Booking::query()->where('source', $source)
                    ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
                    ->whereBetween('created_at', [$since, $until])->sum('total');
                if ($count > 0 || $revenue > 0) {
                    fputcsv($out, [$source->label(), $count, round($revenue, 2)]);
                }
            }

            fputcsv($out, []);
            fputcsv($out, ['Top menu items']);
            fputcsv($out, ['Item', 'Qty', 'Revenue']);
            MenuItem::query()
                ->join('order_items', 'menu_items.id', '=', 'order_items.menu_item_id')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereBetween('orders.created_at', [$since, $until])
                ->whereNotIn('orders.status', [OrderStatus::Cancelled->value])
                ->selectRaw('menu_items.name, SUM(order_items.quantity) as qty, SUM(order_items.quantity * order_items.unit_price) as total')
                ->groupBy('menu_items.id', 'menu_items.name')
                ->orderByDesc('qty')
                ->limit(20)
                ->get()
                ->each(fn ($row) => fputcsv($out, [$row->name, (int) $row->qty, round((float) $row->total, 2)]));

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
