<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Exports\ReportExport;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\Room;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(string $currentTeam, Request $request): InertiaResponse|HttpResponse
    {
        Gate::authorize('viewReports', currentHotel());

        [$since, $until, $days, $from, $to] = $this->range($request);
        $data = $this->reportData($since, $until, $days);

        $format = strtolower($request->string('export')->toString());

        if ($format !== '') {
            return match ($format) {
                'xlsx', 'excel' => $this->exportExcel($data, $since, $until, $days),
                'pdf' => $this->exportPdf($data, $since, $until, $days),
                default => $this->exportCsv($data, $since, $until, $days),
            };
        }

        return Inertia::render('admin/reports/index', [
            'days' => $days,
            'from' => $from,
            'to' => $to,
        ] + $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function reportData(CarbonInterface $since, CarbonInterface $until, int $days): array
    {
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

        return [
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
        ];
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

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportCsv(array $data, Carbon|CarbonInterface $since, Carbon|CarbonInterface $until, int $days): StreamedResponse
    {
        $filename = sprintf('hotel-report-%s-to-%s.csv', $since->toDateString(), $until->toDateString());

        return response()->streamDownload(function () use ($data, $since, $until, $days): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            foreach ($this->exportRows($data, $since, $until, $days) as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportExcel(array $data, Carbon|CarbonInterface $since, Carbon|CarbonInterface $until, int $days): HttpResponse
    {
        $filename = sprintf('hotel-report-%s-to-%s.xlsx', $since->toDateString(), $until->toDateString());

        return Excel::download(
            new ReportExport($this->exportRows($data, $since, $until, $days)),
            $filename,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportPdf(array $data, Carbon|CarbonInterface $since, Carbon|CarbonInterface $until, int $days): HttpResponse
    {
        $filename = sprintf('hotel-report-%s-to-%s.pdf', $since->toDateString(), $until->toDateString());

        return Pdf::loadView('reports.pdf', [
            'hotel' => currentHotel(),
            'data' => $data,
            'since' => $since->toDateString(),
            'until' => $until->toDateString(),
            'days' => $days,
        ])->download($filename);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<int, mixed>>
     */
    private function exportRows(array $data, Carbon|CarbonInterface $since, Carbon|CarbonInterface $until, int $days): array
    {
        $rows = [
            [currentHotel()->name.' - Hotel Report'],
            ['Period', $since->toDateString(), $until->toDateString(), $days.' days'],
            ['Generated', now()->toDateTimeString()],
            [],
            ['Summary'],
            ['Metric', 'Value'],
            ['Revenue', $data['metrics']['revenue']],
            ['Occupancy now (%)', $data['metrics']['occupancyPercent']],
            ['Bookings', $data['metrics']['bookings']],
            ['Orders', $data['metrics']['orders']],
            ['Room charges', $data['metrics']['roomCharges']],
            [],
            ['Daily revenue'],
            ['Date', 'Revenue', 'Orders'],
        ];

        foreach ($data['series'] as $row) {
            $rows[] = [$row['date'], $row['revenue'], $row['orders']];
        }

        $rows[] = [];
        $rows[] = ['Occupancy'];
        $rows[] = ['Date', 'Occupancy %', 'Occupied rooms'];

        foreach ($data['occupancySeries'] as $row) {
            $rows[] = [$row['date'], $row['occupancy'], $row['occupiedRooms']];
        }

        $rows[] = [];
        $rows[] = ['Bookings by status'];
        $rows[] = ['Status', 'Count'];

        foreach ($data['bookingsByStatus'] as $row) {
            $rows[] = [$row['status'], $row['count']];
        }

        $rows[] = [];
        $rows[] = ['Bookings by source'];
        $rows[] = ['Source', 'Count', 'Revenue'];

        foreach ($data['bookingsBySource'] as $row) {
            $rows[] = [$row['source'], $row['count'], $row['revenue']];
        }

        $rows[] = [];
        $rows[] = ['Sales by payment method'];
        $rows[] = ['Method', 'Total'];

        foreach ($data['salesByMethod'] as $row) {
            $rows[] = [$row['method'], $row['total']];
        }

        $rows[] = [];
        $rows[] = ["Today's sales by hour"];
        $rows[] = ['Hour', 'Total'];

        foreach ($data['salesByHour'] as $row) {
            $rows[] = [$row['hour'], $row['total']];
        }

        $rows[] = [];
        $rows[] = ['Top menu items'];
        $rows[] = ['Item', 'Qty', 'Revenue'];

        foreach ($data['topMenuItems'] as $row) {
            $rows[] = [$row['name'], $row['qty'], $row['total']];
        }

        $rows[] = [];
        $rows[] = ['Restaurant sales by category'];
        $rows[] = ['Category', 'Total'];

        foreach ($data['restaurantSalesByCategory'] as $row) {
            $rows[] = [$row['label'], $row['total']];
        }

        $rows[] = [];
        $rows[] = ['Restaurant sales by channel'];
        $rows[] = ['Channel', 'Total'];

        foreach ($data['restaurantSalesByChannel'] as $row) {
            $rows[] = [$row['label'], $row['total']];
        }

        return $rows;
    }
}
