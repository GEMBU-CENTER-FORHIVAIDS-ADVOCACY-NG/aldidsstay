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
use Illuminate\Support\Collection;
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
        $scope = $this->scope($request);
        $data = $this->reportData($scope, $since, $until, $days);
        $format = strtolower($request->string('export')->toString());

        if ($format !== '') {
            return match ($format) {
                'xlsx', 'excel' => $this->exportExcel($scope, $data, $since, $until, $days),
                'pdf' => $this->exportPdf($scope, $data, $since, $until, $days),
                default => $this->exportCsv($scope, $data, $since, $until, $days),
            };
        }

        return Inertia::render('admin/reports/index', [
            'scope' => $scope,
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'report' => $data,
        ]);
    }

    private function scope(Request $request): string
    {
        return strtolower($request->string('scope')->toString()) === 'restaurant'
            ? 'restaurant'
            : 'hotel';
    }

    /**
     * @return array<string, mixed>
     */
    private function reportData(string $scope, CarbonInterface $since, CarbonInterface $until, int $days): array
    {
        return $scope === 'restaurant'
            ? $this->restaurantReport($since, $until, $days)
            : $this->hotelReport($since, $until, $days);
    }

    /**
     * @return array<string, mixed>
     */
    private function hotelReport(CarbonInterface $since, CarbonInterface $until, int $days): array
    {
        $dates = $this->dates($since, $days);
        $bookingType = (new Booking)->getMorphClass();
        $statuses = $this->successfulStatuses();

        $series = $dates->map(function (string $date) use ($bookingType, $statuses): array {
            $revenue = (float) Payment::query()
                ->where('payable_type', $bookingType)
                ->whereDate('paid_at', $date)
                ->whereIn('status', $statuses)
                ->sum('amount');

            return [
                'date' => $date,
                'revenue' => round($revenue, 2),
                'bookings' => Booking::query()
                    ->whereDate('created_at', $date)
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

        $paymentsByMethod = Payment::query()
            ->where('payable_type', $bookingType)
            ->whereBetween('paid_at', [$since, $until])
            ->whereIn('status', $statuses)
            ->selectRaw('provider, SUM(amount) as total')
            ->groupBy('provider')
            ->pluck('total', 'provider');

        $salesByMethod = collect(PaymentProvider::cases())
            ->map(fn (PaymentProvider $provider) => [
                'method' => $provider->label(),
                'total' => round((float) $paymentsByMethod->get($provider->value, 0), 2),
            ])
            ->filter(fn (array $row) => $row['total'] > 0)
            ->values()
            ->all();

        $roomCharges = (float) OrderPayment::query()
            ->where('method', 'room')
            ->whereBetween('paid_at', [$since, $until])
            ->sum('amount');

        if ($roomCharges > 0) {
            $salesByMethod[] = ['method' => 'Room charge', 'total' => round($roomCharges, 2)];
        }

        return [
            'metrics' => [
                'revenue' => round(array_sum(array_column($series, 'revenue')), 2),
                'occupancyPercent' => $roomsTotal > 0 ? round(($roomsOccupied / $roomsTotal) * 100, 1) : 0,
                'bookings' => Booking::query()->whereBetween('created_at', [$since, $until])->count(),
                'orders' => 0,
                'roomCharges' => round($roomCharges, 2),
                'averageOrder' => 0,
                'openShiftId' => null,
            ],
            'series' => $series,
            'occupancySeries' => $occupancySeries,
            'bookingsByStatus' => $bookingsByStatus,
            'bookingsBySource' => $bookingsBySource,
            'salesByMethod' => $salesByMethod,
            'salesByHour' => [],
            'topMenuItems' => [],
            'restaurantSalesByCategory' => [],
            'restaurantSalesByChannel' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function restaurantReport(CarbonInterface $since, CarbonInterface $until, int $days): array
    {
        $dates = $this->dates($since, $days);
        $orderType = (new Order)->getMorphClass();
        $statuses = $this->successfulStatuses();

        $series = $dates->map(function (string $date) use ($orderType, $statuses): array {
            $online = (float) Payment::query()
                ->where('payable_type', $orderType)
                ->whereDate('paid_at', $date)
                ->whereIn('status', $statuses)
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

        $orders = Order::query()
            ->whereBetween('created_at', [$since, $until])
            ->whereNotIn('status', [OrderStatus::Cancelled->value])
            ->count();
        $orderTotal = (float) Order::query()
            ->whereBetween('created_at', [$since, $until])
            ->whereNotIn('status', [OrderStatus::Cancelled->value])
            ->sum('total');

        $onlineByMethod = Payment::query()
            ->where('payable_type', $orderType)
            ->whereBetween('paid_at', [$since, $until])
            ->whereIn('status', $statuses)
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

        if ($roomCharges > 0) {
            $salesByMethod[] = ['method' => 'Room charge', 'total' => round($roomCharges, 2)];
        }

        $hourExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%H', paid_at) AS INTEGER)"
            : 'HOUR(paid_at)';

        $salesByHour = collect(range(0, 23))->map(function (int $hour) use ($orderType, $statuses, $hourExpr): array {
            $online = (float) Payment::query()
                ->where('payable_type', $orderType)
                ->whereDate('paid_at', today())
                ->whereRaw($hourExpr.' = ?', [$hour])
                ->whereIn('status', $statuses)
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

        $openShift = PosShift::query()->whereNull('closed_at')->latest('opened_at')->first();

        return [
            'metrics' => [
                'revenue' => round(array_sum(array_column($series, 'revenue')), 2),
                'occupancyPercent' => 0,
                'bookings' => 0,
                'orders' => $orders,
                'roomCharges' => round($roomCharges, 2),
                'averageOrder' => $orders > 0 ? round($orderTotal / $orders, 2) : 0,
                'openShiftId' => $openShift?->id,
            ],
            'series' => $series,
            'occupancySeries' => [],
            'bookingsByStatus' => [],
            'bookingsBySource' => [],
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
     * @return Collection<int, string>
     */
    private function dates(CarbonInterface $since, int $days): Collection
    {
        return collect(range(0, $days - 1))
            ->map(fn (int $offset) => $since->copy()->addDays($offset)->toDateString());
    }

    /**
     * @return array<int, PaymentStatus>
     */
    private function successfulStatuses(): array
    {
        return [PaymentStatus::Successful, PaymentStatus::PartiallyRefunded];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportCsv(string $scope, array $data, CarbonInterface $since, CarbonInterface $until, int $days): StreamedResponse
    {
        $filename = $this->filename($scope, $since, $until, 'csv');

        return response()->streamDownload(function () use ($scope, $data, $since, $until, $days): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            foreach ($this->exportRows($scope, $data, $since, $until, $days) as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportExcel(string $scope, array $data, CarbonInterface $since, CarbonInterface $until, int $days): HttpResponse
    {
        return Excel::download(
            new ReportExport(
                $this->exportRows($scope, $data, $since, $until, $days),
                $this->reportTitle($scope),
            ),
            $this->filename($scope, $since, $until, 'xlsx'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportPdf(string $scope, array $data, CarbonInterface $since, CarbonInterface $until, int $days): HttpResponse
    {
        return Pdf::loadView('reports.pdf', [
            'hotel' => currentHotel(),
            'scope' => $scope,
            'report' => $data,
            'since' => $since->toDateString(),
            'until' => $until->toDateString(),
            'days' => $days,
        ])->download($this->filename($scope, $since, $until, 'pdf'));
    }

    private function filename(string $scope, CarbonInterface $since, CarbonInterface $until, string $extension): string
    {
        return sprintf(
            '%s-report-%s-to-%s.%s',
            $scope,
            $since->toDateString(),
            $until->toDateString(),
            $extension,
        );
    }

    private function reportTitle(string $scope): string
    {
        return $scope === 'restaurant' ? 'Restaurant Report' : 'Hotel Report';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<int, mixed>>
     */
    private function exportRows(string $scope, array $data, CarbonInterface $since, CarbonInterface $until, int $days): array
    {
        $rows = [
            [currentHotel()->name.' - '.$this->reportTitle($scope)],
            ['Period', $since->toDateString(), $until->toDateString(), $days.' days'],
            ['Generated', now()->toDateTimeString()],
            [],
        ];

        if ($scope === 'restaurant') {
            return array_merge($rows, $this->restaurantExportRows($data));
        }

        return array_merge($rows, $this->hotelExportRows($data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<int, mixed>>
     */
    private function hotelExportRows(array $data): array
    {
        $rows = [
            ['Summary'],
            ['Metric', 'Value'],
            ['Revenue', $data['metrics']['revenue']],
            ['Occupancy now (%)', $data['metrics']['occupancyPercent']],
            ['Bookings', $data['metrics']['bookings']],
            ['Room charges', $data['metrics']['roomCharges']],
            [],
            ['Daily revenue'],
            ['Date', 'Revenue', 'Bookings'],
        ];

        foreach ($data['series'] as $row) {
            $rows[] = [$row['date'], $row['revenue'], $row['bookings']];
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

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<int, mixed>>
     */
    private function restaurantExportRows(array $data): array
    {
        $rows = [
            ['Summary'],
            ['Metric', 'Value'],
            ['Revenue', $data['metrics']['revenue']],
            ['Orders', $data['metrics']['orders']],
            ['Average order', $data['metrics']['averageOrder']],
            ['Room charges', $data['metrics']['roomCharges']],
            [],
            ['Daily revenue'],
            ['Date', 'Revenue', 'Orders'],
        ];

        foreach ($data['series'] as $row) {
            $rows[] = [$row['date'], $row['revenue'], $row['orders']];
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
