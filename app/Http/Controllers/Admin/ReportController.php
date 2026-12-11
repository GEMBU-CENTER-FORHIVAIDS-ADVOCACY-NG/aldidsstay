<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Enums\WalletTransactionCategory;
use App\Enums\WalletTransactionType;
use App\Exports\ReportExport;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\InventoryItem;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\Room;
use App\Models\StockMovement;
use App\Models\WalletTransaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
        $format = strtolower($request->string('export')->toString());
        $data = $this->reportData($scope, $since, $until, $days, $format !== '', $format !== '', $format !== '');

        if ($format !== '') {
            return match ($format) {
                'xlsx', 'excel' => $this->exportExcel($scope, $data, $since, $until, $days),
                'pdf' => $this->exportPdf($scope, $data, $since, $until, $days, $request->boolean('print')),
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

    public function items(string $currentTeam, Request $request): InertiaResponse|HttpResponse
    {
        Gate::authorize('viewReports', currentHotel());

        [$since, $until, $days, $from, $to] = $this->range($request);
        $format = strtolower($request->string('export')->toString());
        $totals = $this->salesByItemTotals($since, $until);

        if ($format !== '') {
            $rows = $this->salesByItemsQuery($since, $until)
                ->get()
                ->map(fn ($row) => [
                    $row->name,
                    $row->category,
                    (int) $row->qty,
                    round((float) $row->total, 2),
                ])
                ->all();

            return $this->exportBreakdowns('Sales by items', 'restaurant-item-sales', [[
                'title' => 'Sales by items',
                'headers' => ['Item', 'Category', 'Quantity sold', 'Revenue'],
                'rows' => $rows,
                'totals' => $this->grandTotalRow($rows, 4, [2 => 2, 3 => 3]),
            ]], $since, $until, $format, $request->boolean('print'));
        }

        $items = $this->salesByItemsQuery($since, $until)
            ->paginate(25)
            ->withQueryString()
            ->through(fn ($row) => $this->salesByItemRow($row));

        return Inertia::render('admin/reports/items', [
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'items' => $items,
        ]);
    }

    public function customers(string $currentTeam, Request $request): InertiaResponse|HttpResponse
    {
        Gate::authorize('viewReports', currentHotel());

        [$since, $until, $days, $from, $to] = $this->range($request);
        $format = strtolower($request->string('export')->toString());
        $totals = $this->salesByCustomersTotals($since, $until);

        if ($format !== '') {
            $rows = $this->salesByCustomersQuery($since, $until)
                ->get()
                ->map(fn ($row) => [
                    $row->name,
                    $row->email,
                    (int) $row->orders,
                    round((float) $row->total, 2),
                ])
                ->all();

            return $this->exportBreakdowns('Sales by customer', 'restaurant-customer-sales', [[
                'title' => 'Sales by customer',
                'headers' => ['Customer', 'Email', 'Orders', 'Revenue'],
                'rows' => $rows,
                'totals' => $this->grandTotalRow($rows, 4, [2 => 2, 3 => 3]),
            ]], $since, $until, $format, $request->boolean('print'));
        }

        $customers = $this->salesByCustomersQuery($since, $until)
            ->paginate(25)
            ->withQueryString()
            ->through(fn ($row) => $this->salesByCustomerRow($row));

        return Inertia::render('admin/reports/customers', [
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'customers' => $customers,
        ]);
    }

    public function roomsGuests(string $currentTeam, Request $request): InertiaResponse|HttpResponse
    {
        Gate::authorize('viewReports', currentHotel());

        [$since, $until, $days, $from, $to] = $this->range($request);
        $format = strtolower($request->string('export')->toString());
        $guestTotals = $this->salesByGuestsTotals($since, $until);
        $roomTotals = $this->salesByRoomsTotals($since, $until);

        if ($format !== '') {
            $guests = $this->salesByGuestsQuery($since, $until)
                ->get()
                ->map(fn ($row) => [
                    $row->name,
                    $row->email,
                    (int) $row->bookings,
                    round((float) $row->total, 2),
                ])
                ->all();
            $rooms = $this->salesByRoomsQuery($since, $until)
                ->get()
                ->map(fn ($row) => [
                    $row->room,
                    $row->category,
                    (int) $row->bookings,
                    round((float) $row->total, 2),
                ])
                ->all();

            return $this->exportBreakdowns('Sales by guest and room', 'hotel-guest-room-sales', [
                [
                    'title' => 'Sales by guest',
                    'headers' => ['Guest', 'Email', 'Bookings', 'Revenue'],
                    'rows' => $guests,
                    'totals' => $this->grandTotalRow($guests, 4, [2 => 2, 3 => 3]),
                ],
                [
                    'title' => 'Sales by room',
                    'headers' => ['Room', 'Category', 'Bookings', 'Revenue'],
                    'rows' => $rooms,
                    'totals' => $this->grandTotalRow($rooms, 4, [2 => 2, 3 => 3]),
                ],
            ], $since, $until, $format, $request->boolean('print'));
        }

        $guests = $this->salesByGuestsQuery($since, $until)
            ->paginate(25, ['*'], 'guests_page')
            ->withQueryString()
            ->through(fn ($row) => $this->salesByGuestRow($row));
        $rooms = $this->salesByRoomsQuery($since, $until)
            ->paginate(25, ['*'], 'rooms_page')
            ->withQueryString()
            ->through(fn ($row) => $this->salesByRoomRow($row));

        return Inertia::render('admin/reports/rooms-guests', [
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'guestTotals' => $guestTotals,
            'roomTotals' => $roomTotals,
            'guests' => $guests,
            'rooms' => $rooms,
        ]);
    }

    public function inventory(string $currentTeam, Request $request): InertiaResponse|HttpResponse
    {
        Gate::authorize('viewReports', currentHotel());

        [$since, $until, $days, $from, $to] = $this->range($request);
        $format = strtolower($request->string('export')->toString());

        $items = InventoryItem::query()
            ->withCount(['movements as movements_count' => fn ($q) => $q->whereBetween('created_at', [$since, $until])])
            ->orderBy('name')
            ->get();

        $lowStock = $items->filter(fn ($i) => $i->is_active && (float) $i->current_stock <= (float) $i->reorder_level)->values();
        $outOfStock = $items->filter(fn ($i) => $i->is_active && (float) $i->current_stock <= 0)->values();
        $stockValue = round((float) $items->sum(fn ($i) => (float) $i->current_stock * (float) ($i->unit_cost ?? 0)), 2);

        $movements = StockMovement::query()
            ->whereBetween('created_at', [$since, $until])
            ->selectRaw('type, COUNT(*) as count, SUM(CASE WHEN quantity < 0 THEN ABS(quantity) ELSE 0 END) as qty_out, SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as qty_in')
            ->groupBy('type')
            ->get()
            ->map(fn ($r) => [
                'type' => $r->type,
                'count' => (int) $r->count,
                'qtyIn' => round((float) $r->qty_in, 3),
                'qtyOut' => round((float) $r->qty_out, 3),
            ])->values()->all();

        $consumption = StockMovement::query()
            ->join('inventory_items', 'stock_movements.inventory_item_id', '=', 'inventory_items.id')
            ->where('stock_movements.type', 'sale')
            ->whereBetween('stock_movements.created_at', [$since, $until])
            ->selectRaw('inventory_items.id, inventory_items.name, inventory_items.unit, SUM(ABS(stock_movements.quantity)) as qty, COUNT(stock_movements.id) as movements')
            ->groupBy('inventory_items.id', 'inventory_items.name', 'inventory_items.unit')
            ->orderByDesc('qty')
            ->limit(15)
            ->get()
            ->map(fn ($r) => [
                'name' => $r->name,
                'unit' => $r->unit,
                'quantity' => round((float) $r->qty, 3),
                'movements' => (int) $r->movements,
            ])->values()->all();

        $recent = StockMovement::query()
            ->with(['inventoryItem:id,name,unit', 'creator:id,name'])
            ->whereBetween('created_at', [$since, $until])
            ->latest()
            ->limit(25)
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'item' => $m->inventoryItem?->name,
                'unit' => $m->inventoryItem?->unit,
                'type' => $m->type,
                'quantity' => (float) $m->quantity,
                'balanceAfter' => $m->balance_after === null ? null : (float) $m->balance_after,
                'reason' => $m->reason,
                'by' => $m->creator?->name,
                'createdAt' => $m->created_at?->toDayDateTimeString(),
            ])->values()->all();

        $rows = $items->map(fn ($i) => [
            'id' => $i->id,
            'name' => $i->name,
            'sku' => $i->sku,
            'unit' => $i->unit,
            'currentStock' => (float) $i->current_stock,
            'reorderLevel' => (float) $i->reorder_level,
            'unitCost' => $i->unit_cost === null ? null : (float) $i->unit_cost,
            'stockValue' => round((float) $i->current_stock * (float) ($i->unit_cost ?? 0), 2),
            'isActive' => $i->is_active,
            'isLowStock' => $i->is_active && (float) $i->current_stock <= (float) $i->reorder_level,
            'movementsCount' => (int) ($i->movements_count ?? 0),
        ])->values()->all();

        $report = [
            'summary' => [
                'items' => $items->count(),
                'active' => $items->where('is_active', true)->count(),
                'lowStock' => $lowStock->count(),
                'outOfStock' => $outOfStock->count(),
                'stockValue' => $stockValue,
                'movements' => (int) StockMovement::query()->whereBetween('created_at', [$since, $until])->count(),
            ],
            'items' => $rows,
            'movementTypes' => $movements,
            'consumption' => $consumption,
            'recentMovements' => $recent,
        ];

        if ($format !== '') {
            $exportRows = collect($rows)->map(fn ($r) => [
                $r['name'], $r['sku'] ?? '', $r['unit'], $r['currentStock'], $r['reorderLevel'],
                $r['unitCost'] ?? '', $r['stockValue'], $r['isActive'] ? 'Active' : 'Inactive',
                $r['isLowStock'] ? 'Yes' : 'No', $r['movementsCount'],
            ])->all();

            return $this->exportBreakdowns('Inventory report', 'inventory-report', [[
                'title' => 'Inventory items',
                'headers' => ['Item', 'SKU', 'Unit', 'Current stock', 'Reorder level', 'Unit cost', 'Stock value', 'Status', 'Low stock', 'Movements'],
                'rows' => $exportRows,
            ]], $since, $until, $format, $request->boolean('print'));
        }

        return Inertia::render('admin/reports/inventory', [
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'report' => $report,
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
    private function reportData(string $scope, CarbonInterface $since, CarbonInterface $until, int $days, bool $includeSalesByItems, bool $includeSalesByCustomers, bool $includeHotelSalesDetails): array
    {
        return $scope === 'restaurant'
            ? $this->restaurantReport($since, $until, $days, $includeSalesByItems, $includeSalesByCustomers)
            : $this->hotelReport($since, $until, $days, $includeHotelSalesDetails);
    }

    /**
     * @return array<string, mixed>
     */
    private function hotelReport(CarbonInterface $since, CarbonInterface $until, int $days, bool $includeSalesDetails): array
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

        $salesByGuest = $includeSalesDetails
            ? $this->salesByGuestsQuery($since, $until)
                ->get()
                ->map(fn ($row) => $this->salesByGuestRow($row))
                ->values()
                ->all()
            : [];

        $salesByRoom = $includeSalesDetails
            ? $this->salesByRoomsQuery($since, $until)
                ->get()
                ->map(fn ($row) => $this->salesByRoomRow($row))
                ->values()
                ->all()
            : [];

        $salesByRoomCategory = Booking::query()
            ->join('rooms', 'bookings.room_id', '=', 'rooms.id')
            ->join('room_types', 'rooms.room_type_id', '=', 'room_types.id')
            ->whereBetween('bookings.created_at', [$since, $until])
            ->whereNotIn('bookings.status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->selectRaw('room_types.name as category, COUNT(DISTINCT rooms.id) as rooms, COUNT(bookings.id) as bookings, SUM(bookings.total) as total')
            ->groupBy('room_types.id', 'room_types.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'rooms' => (int) $row->rooms,
                'bookings' => (int) $row->bookings,
                'total' => round((float) $row->total, 2),
            ])->values()->all();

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

        $walletFunding = $this->walletFundingTotal($since, $until);

        if ($walletFunding > 0) {
            $salesByMethod[] = ['method' => 'Wallet funding', 'total' => $walletFunding];
        }

        return [
            'metrics' => [
                'revenue' => round(array_sum(array_column($series, 'revenue')), 2),
                'occupancyPercent' => $roomsTotal > 0 ? round(($roomsOccupied / $roomsTotal) * 100, 1) : 0,
                'bookings' => Booking::query()->whereBetween('created_at', [$since, $until])->count(),
                'orders' => 0,
                'roomCharges' => round($roomCharges, 2),
                'walletFunding' => $walletFunding,
                'averageOrder' => 0,
                'openShiftId' => null,
            ],
            'series' => $series,
            'occupancySeries' => $occupancySeries,
            'bookingsByStatus' => $bookingsByStatus,
            'bookingsBySource' => $bookingsBySource,
            'salesByMethod' => $salesByMethod,
            'salesByGuest' => $salesByGuest,
            'salesByRoom' => $salesByRoom,
            'salesByRoomCategory' => $salesByRoomCategory,
            'salesByCustomer' => [],
            'salesByItems' => [],
            'restaurantSalesByCategory' => [],
            'restaurantSalesByChannel' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function restaurantReport(CarbonInterface $since, CarbonInterface $until, int $days, bool $includeSalesByItems, bool $includeSalesByCustomers): array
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

        $walletFunding = $this->walletFundingTotal($since, $until);

        if ($walletFunding > 0) {
            $salesByMethod[] = ['method' => 'Wallet funding', 'total' => $walletFunding];
        }

        $salesByCustomer = $includeSalesByCustomers
            ? $this->salesByCustomersQuery($since, $until)
                ->get()
                ->map(fn ($row) => $this->salesByCustomerRow($row))
                ->values()
                ->all()
            : [];

        $salesByItems = $includeSalesByItems
            ? $this->salesByItemsQuery($since, $until)
                ->get()
                ->map(fn ($row) => $this->salesByItemRow($row))
                ->values()
                ->all()
            : [];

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
                'walletFunding' => $walletFunding,
                'averageOrder' => $orders > 0 ? round($orderTotal / $orders, 2) : 0,
                'openShiftId' => $openShift?->id,
            ],
            'series' => $series,
            'occupancySeries' => [],
            'bookingsByStatus' => [],
            'bookingsBySource' => [],
            'salesByMethod' => $salesByMethod,
            'salesByGuest' => [],
            'salesByRoom' => [],
            'salesByRoomCategory' => [],
            'salesByCustomer' => $salesByCustomer,
            'salesByItems' => $salesByItems,
            'restaurantSalesByCategory' => $restaurantSalesByCategory,
            'restaurantSalesByChannel' => $restaurantSalesByChannel,
        ];
    }

    /**
     * @return Builder<Booking>
     */
    private function salesByGuestsQuery(CarbonInterface $since, CarbonInterface $until): Builder
    {
        return Booking::query()
            ->leftJoin('guests', 'bookings.guest_id', '=', 'guests.id')
            ->whereBetween('bookings.created_at', [$since, $until])
            ->whereNotIn('bookings.status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->selectRaw("bookings.guest_id as id, COALESCE(guests.full_name, 'Walk-in guest') as name, guests.email as email, COUNT(bookings.id) as bookings, SUM(bookings.total) as total")
            ->groupBy('bookings.guest_id', 'guests.full_name', 'guests.email')
            ->orderByDesc('total')
            ->orderBy('guests.full_name')
            ->orderBy('bookings.guest_id');
    }

    /**
     * @return array{id: int|null, name: string, email: string|null, bookings: int, total: float}
     */
    private function salesByGuestRow(object $row): array
    {
        return [
            'id' => $row->id !== null ? (int) $row->id : null,
            'name' => $row->name,
            'email' => $row->email,
            'bookings' => (int) $row->bookings,
            'total' => round((float) $row->total, 2),
        ];
    }

    /**
     * @return Builder<Booking>
     */
    private function salesByRoomsQuery(CarbonInterface $since, CarbonInterface $until): Builder
    {
        return Booking::query()
            ->join('rooms', 'bookings.room_id', '=', 'rooms.id')
            ->leftJoin('room_types', 'rooms.room_type_id', '=', 'room_types.id')
            ->whereBetween('bookings.created_at', [$since, $until])
            ->whereNotIn('bookings.status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->selectRaw("rooms.id as id, rooms.number as room, COALESCE(room_types.name, 'Uncategorised') as category, COUNT(bookings.id) as bookings, SUM(bookings.total) as total")
            ->groupBy('rooms.id', 'rooms.number', 'room_types.name')
            ->orderByDesc('total')
            ->orderBy('rooms.number')
            ->orderBy('rooms.id');
    }

    /**
     * @return array{id: int, room: string, category: string, bookings: int, total: float}
     */
    private function salesByRoomRow(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'room' => $row->room,
            'category' => $row->category,
            'bookings' => (int) $row->bookings,
            'total' => round((float) $row->total, 2),
        ];
    }

    /**
     * @return Builder<Order>
     */
    private function salesByCustomersQuery(CarbonInterface $since, CarbonInterface $until): Builder
    {
        return Order::query()
            ->leftJoin('guests', 'orders.guest_id', '=', 'guests.id')
            ->whereBetween('orders.created_at', [$since, $until])
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value])
            ->selectRaw("orders.guest_id as id, COALESCE(guests.full_name, 'Walk-in customer') as name, guests.email as email, COUNT(orders.id) as orders, SUM(orders.total) as total")
            ->groupBy('orders.guest_id', 'guests.full_name', 'guests.email')
            ->orderByDesc('total')
            ->orderBy('guests.full_name')
            ->orderBy('orders.guest_id');
    }

    /**
     * @return array{id: int|null, name: string, email: string|null, orders: int, total: float}
     */
    private function salesByCustomerRow(object $row): array
    {
        return [
            'id' => $row->id !== null ? (int) $row->id : null,
            'name' => $row->name,
            'email' => $row->email,
            'orders' => (int) $row->orders,
            'total' => round((float) $row->total, 2),
        ];
    }

    /**
     * @return Builder<MenuItem>
     */
    private function salesByItemsQuery(CarbonInterface $since, CarbonInterface $until): Builder
    {
        return MenuItem::query()
            ->join('order_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('menu_categories', 'menu_categories.id', '=', 'menu_items.category_id')
            ->whereBetween('orders.created_at', [$since, $until])
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value])
            ->selectRaw("menu_items.id as id, menu_items.name as name, COALESCE(menu_categories.name, 'Uncategorised') as category, SUM(order_items.quantity) as qty, SUM(order_items.quantity * order_items.unit_price) as total")
            ->groupBy('menu_items.id', 'menu_items.name', 'menu_categories.name')
            ->orderByDesc('total')
            ->orderBy('menu_items.name')
            ->orderBy('menu_items.id');
    }

    /**
     * @return array{id: int, name: string, category: string, qty: int, total: float}
     */
    private function salesByItemRow(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'name' => $row->name,
            'category' => $row->category,
            'qty' => (int) $row->qty,
            'total' => round((float) $row->total, 2),
        ];
    }

    /** @return array{qty: int, total: float} */
    private function salesByItemTotals(CarbonInterface $since, CarbonInterface $until): array
    {
        $totals = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.created_at', [$since, $until])
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value])
            ->selectRaw('COALESCE(SUM(order_items.quantity), 0) as qty, COALESCE(SUM(order_items.quantity * order_items.unit_price), 0) as total')
            ->first();

        return [
            'qty' => (int) $totals->qty,
            'total' => round((float) $totals->total, 2),
        ];
    }

    /** @return array{orders: int, total: float} */
    private function salesByCustomersTotals(CarbonInterface $since, CarbonInterface $until): array
    {
        $totals = Order::query()
            ->whereBetween('created_at', [$since, $until])
            ->whereNotIn('status', [OrderStatus::Cancelled->value])
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total), 0) as total')
            ->first();

        return [
            'orders' => (int) $totals->orders,
            'total' => round((float) $totals->total, 2),
        ];
    }

    /** @return array{bookings: int, total: float} */
    private function salesByGuestsTotals(CarbonInterface $since, CarbonInterface $until): array
    {
        $totals = Booking::query()
            ->whereBetween('created_at', [$since, $until])
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->selectRaw('COUNT(*) as bookings, COALESCE(SUM(total), 0) as total')
            ->first();

        return [
            'bookings' => (int) $totals->bookings,
            'total' => round((float) $totals->total, 2),
        ];
    }

    /** @return array{bookings: int, total: float} */
    private function salesByRoomsTotals(CarbonInterface $since, CarbonInterface $until): array
    {
        $totals = Booking::query()
            ->join('rooms', 'bookings.room_id', '=', 'rooms.id')
            ->whereBetween('bookings.created_at', [$since, $until])
            ->whereNotIn('bookings.status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->selectRaw('COUNT(bookings.id) as bookings, COALESCE(SUM(bookings.total), 0) as total')
            ->first();

        return [
            'bookings' => (int) $totals->bookings,
            'total' => round((float) $totals->total, 2),
        ];
    }

    /**
     * @param  array<int, array<int|string, mixed>>  $rows
     * @param  array<int, int|string>  $sumColumns  Output column index mapped to source column key
     * @return array<int, mixed>
     */
    private function grandTotalRow(array $rows, int $columnCount, array $sumColumns): array
    {
        $total = array_fill(0, $columnCount, '');
        $total[0] = 'Grand total';

        foreach ($sumColumns as $column => $sourceColumn) {
            $total[$column] = round(array_sum(array_map(
                fn (array $row) => (float) ($row[$sourceColumn] ?? 0),
                $rows,
            )), 2);
        }

        return $total;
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
            $endDate = $to->copy()->startOfDay();
            $days = max(1, min(90, (int) $since->diffInDays($endDate) + 1));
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

    private function walletFundingTotal(CarbonInterface $since, CarbonInterface $until): float
    {
        return round((float) WalletTransaction::query()
            ->where('category', WalletTransactionCategory::Topup)
            ->where('type', WalletTransactionType::Credit)
            ->whereBetween('created_at', [$since, $until])
            ->sum('amount'), 2);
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
    private function exportPdf(string $scope, array $data, CarbonInterface $since, CarbonInterface $until, int $days, bool $inline = false): HttpResponse
    {
        $filename = $this->filename($scope, $since, $until, 'pdf');
        $pdf = Pdf::loadView('reports.pdf', [
            'hotel' => currentHotel(),
            'scope' => $scope,
            'report' => $data,
            'since' => $since->toDateString(),
            'until' => $until->toDateString(),
            'days' => $days,
        ]);

        return $inline ? $pdf->stream($filename) : $pdf->download($filename);
    }

    /**
     * @param  array<int, array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>, totals?: array<int, mixed>}>  $sections
     */
    private function exportBreakdowns(string $title, string $filenamePrefix, array $sections, CarbonInterface $since, CarbonInterface $until, string $format, bool $inline = false): HttpResponse
    {
        $rows = [
            [currentHotel()->name.' - '.$title],
            ['Period', $since->toDateString(), $until->toDateString()],
            ['Generated', now()->toDateTimeString()],
            [],
        ];

        foreach ($sections as $section) {
            $rows[] = [$section['title']];
            $rows[] = $section['headers'];
            foreach ($section['rows'] as $row) {
                $rows[] = $row;
            }
            if (isset($section['totals'])) {
                $rows[] = $section['totals'];
            }
            $rows[] = [];
        }

        $extension = match (true) {
            in_array($format, ['xlsx', 'excel'], true) => 'xlsx',
            $format === 'pdf' => 'pdf',
            default => 'csv',
        };
        $filename = sprintf(
            '%s-%s-to-%s.%s',
            $filenamePrefix,
            $since->toDateString(),
            $until->toDateString(),
            $extension,
        );

        if ($extension === 'xlsx') {
            return Excel::download(new ReportExport($rows, $title), $filename);
        }

        if ($extension === 'pdf') {
            $pdf = Pdf::loadView('reports.breakdown-pdf', [
                'hotel' => currentHotel(),
                'title' => $title,
                'sections' => $sections,
                'since' => $since->toDateString(),
                'until' => $until->toDateString(),
            ]);

            return $inline ? $pdf->stream($filename) : $pdf->download($filename);
        }

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            foreach ($rows as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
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
            ['Grand total revenue', $data['metrics']['revenue']],
            ['Occupancy now (%)', $data['metrics']['occupancyPercent']],
            ['Grand total bookings', $data['metrics']['bookings']],
            ['Grand total room charges', $data['metrics']['roomCharges']],
            ['Wallet funding', $data['metrics']['walletFunding']],
            [],
            ['Daily revenue'],
            ['Date', 'Revenue', 'Bookings'],
        ];

        foreach ($data['series'] as $row) {
            $rows[] = [$row['date'], $row['revenue'], $row['bookings']];
        }
        $rows[] = $this->grandTotalRow($data['series'], 3, [1 => 'revenue', 2 => 'bookings']);

        $rows[] = [];
        $rows[] = ['Occupancy'];
        $rows[] = ['Date', 'Occupancy %', 'Occupied rooms'];

        foreach ($data['occupancySeries'] as $row) {
            $rows[] = [$row['date'], $row['occupancy'], $row['occupiedRooms']];
        }
        $rows[] = $this->grandTotalRow($data['occupancySeries'], 3, [2 => 'occupiedRooms']);

        $rows[] = [];
        $rows[] = ['Bookings by status'];
        $rows[] = ['Status', 'Count'];

        foreach ($data['bookingsByStatus'] as $row) {
            $rows[] = [$row['status'], $row['count']];
        }
        $rows[] = $this->grandTotalRow($data['bookingsByStatus'], 2, [1 => 'count']);

        $rows[] = [];
        $rows[] = ['Bookings by source'];
        $rows[] = ['Source', 'Count', 'Revenue'];

        foreach ($data['bookingsBySource'] as $row) {
            $rows[] = [$row['source'], $row['count'], $row['revenue']];
        }
        $rows[] = $this->grandTotalRow($data['bookingsBySource'], 3, [1 => 'count', 2 => 'revenue']);

        $rows[] = [];
        $rows[] = ['Sales by guest'];
        $rows[] = ['Guest', 'Email', 'Bookings', 'Revenue'];

        foreach ($data['salesByGuest'] as $row) {
            $rows[] = [$row['name'], $row['email'], $row['bookings'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['salesByGuest'], 4, [2 => 'bookings', 3 => 'total']);

        $rows[] = [];
        $rows[] = ['Sales by room'];
        $rows[] = ['Room', 'Category', 'Bookings', 'Revenue'];

        foreach ($data['salesByRoom'] as $row) {
            $rows[] = [$row['room'], $row['category'], $row['bookings'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['salesByRoom'], 4, [2 => 'bookings', 3 => 'total']);

        $rows[] = [];
        $rows[] = ['Sales by room category'];
        $rows[] = ['Category', 'Rooms', 'Bookings', 'Revenue'];

        foreach ($data['salesByRoomCategory'] as $row) {
            $rows[] = [$row['category'], $row['rooms'], $row['bookings'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['salesByRoomCategory'], 4, [1 => 'rooms', 2 => 'bookings', 3 => 'total']);

        $rows[] = [];
        $rows[] = ['Sales by payment method'];
        $rows[] = ['Method', 'Total'];

        foreach ($data['salesByMethod'] as $row) {
            $rows[] = [$row['method'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['salesByMethod'], 2, [1 => 'total']);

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
            ['Grand total revenue', $data['metrics']['revenue']],
            ['Grand total orders', $data['metrics']['orders']],
            ['Average order', $data['metrics']['averageOrder']],
            ['Grand total room charges', $data['metrics']['roomCharges']],
            ['Wallet funding', $data['metrics']['walletFunding']],
            [],
            ['Daily revenue'],
            ['Date', 'Revenue', 'Orders'],
        ];

        foreach ($data['series'] as $row) {
            $rows[] = [$row['date'], $row['revenue'], $row['orders']];
        }
        $rows[] = $this->grandTotalRow($data['series'], 3, [1 => 'revenue', 2 => 'orders']);

        $rows[] = [];
        $rows[] = ['Sales by payment method'];
        $rows[] = ['Method', 'Total'];

        foreach ($data['salesByMethod'] as $row) {
            $rows[] = [$row['method'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['salesByMethod'], 2, [1 => 'total']);

        $rows[] = [];
        $rows[] = ['Sales by customer'];
        $rows[] = ['Customer', 'Email', 'Orders', 'Revenue'];

        foreach ($data['salesByCustomer'] as $row) {
            $rows[] = [$row['name'], $row['email'], $row['orders'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['salesByCustomer'], 4, [2 => 'orders', 3 => 'total']);

        $rows[] = [];
        $rows[] = ['Sales by items'];
        $rows[] = ['Item', 'Category', 'Qty', 'Revenue'];

        foreach ($data['salesByItems'] as $row) {
            $rows[] = [$row['name'], $row['category'], $row['qty'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['salesByItems'], 4, [2 => 'qty', 3 => 'total']);

        $rows[] = [];
        $rows[] = ['Restaurant sales by category'];
        $rows[] = ['Category', 'Total'];

        foreach ($data['restaurantSalesByCategory'] as $row) {
            $rows[] = [$row['label'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['restaurantSalesByCategory'], 2, [1 => 'total']);

        $rows[] = [];
        $rows[] = ['Restaurant sales by channel'];
        $rows[] = ['Channel', 'Total'];

        foreach ($data['restaurantSalesByChannel'] as $row) {
            $rows[] = [$row['label'], $row['total']];
        }
        $rows[] = $this->grandTotalRow($data['restaurantSalesByChannel'], 2, [1 => 'total']);

        return $rows;
    }
}
