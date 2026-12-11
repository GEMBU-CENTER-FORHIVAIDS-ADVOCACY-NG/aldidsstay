<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $scope === 'restaurant' ? 'Restaurant report' : 'Hotel report' }}</title>
    <style>
        @page { margin: 28px 30px; }
        * { box-sizing: border-box; }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10px;
            color: #2b2118;
            margin: 0;
        }
        h1 {
            font-size: 18px;
            margin: 0 0 3px;
            color: #3f2e12;
        }
        .muted { color: #6b7280; }
        .meta { font-size: 9px; margin-bottom: 16px; }
        .badge {
            display: inline-block;
            margin-bottom: 6px;
            padding: 2px 7px;
            border-radius: 3px;
            background: #f3f0e8;
            border: 1px solid #d8cfb8;
            color: #5b4632;
            font-size: 8px;
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }
        h2 {
            font-size: 11px;
            margin: 16px 0 5px;
            padding-bottom: 3px;
            border-bottom: 1.5px solid #a67c2e;
            color: #3f2e12;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }
        th, td {
            border: 1px solid #d6d3d1;
            padding: 4px 6px;
            text-align: left;
            vertical-align: top;
        }
        th {
            background: #f3f0e8;
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #5b4632;
        }
        td.num, th.num { text-align: right; }
        .summary td:first-child { width: 55%; color: #6b7280; }
        .summary td:last-child { font-weight: bold; }
        tr.total td { font-weight: bold; background: #f3f0e8; }
        .empty { color: #6b7280; font-style: italic; }
        .footer {
            margin-top: 18px;
            padding-top: 6px;
            border-top: 1px solid #d6d3d1;
            font-size: 8px;
            color: #6b7280;
        }
    </style>
</head>
<body>
    <span class="badge">{{ $scope === 'restaurant' ? 'Restaurant' : 'Hotel' }} report</span>
    <h1>{{ $hotel?->name ?? 'Hotel' }}</h1>
    <p class="meta muted">
        {{ $since }} to {{ $until }} ({{ $days }} days)
        &middot; Generated {{ now()->toDateTimeString() }}
    </p>

    <h2>Summary</h2>
    <table class="summary">
        <tr><td>Grand total revenue</td><td class="num">NGN {{ number_format($report['metrics']['revenue'], 2) }}</td></tr>
        @if ($scope === 'restaurant')
            <tr><td>Grand total orders</td><td class="num">{{ $report['metrics']['orders'] }}</td></tr>
            <tr><td>Average order</td><td class="num">NGN {{ number_format($report['metrics']['averageOrder'], 2) }}</td></tr>
        @else
            <tr><td>Occupancy now</td><td class="num">{{ $report['metrics']['occupancyPercent'] }}%</td></tr>
            <tr><td>Grand total bookings</td><td class="num">{{ $report['metrics']['bookings'] }}</td></tr>
        @endif
        <tr><td>Grand total room charges</td><td class="num">NGN {{ number_format($report['metrics']['roomCharges'], 2) }}</td></tr>
        <tr><td>Wallet funding</td><td class="num">NGN {{ number_format($report['metrics']['walletFunding'], 2) }}</td></tr>
    </table>

    <h2>Daily revenue</h2>
    <table>
        @if ($scope === 'restaurant')
            <thead><tr><th>Date</th><th class="num">Revenue</th><th class="num">Orders</th></tr></thead>
            <tbody>
                @foreach ($report['series'] as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td class="num">{{ number_format($row['revenue'], 2) }}</td>
                        <td class="num">{{ $row['orders'] }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td>Grand total</td>
                    <td class="num">{{ number_format(array_sum(array_column($report['series'], 'revenue')), 2) }}</td>
                    <td class="num">{{ array_sum(array_column($report['series'], 'orders')) }}</td>
                </tr>
            </tbody>
        @else
            <thead><tr><th>Date</th><th class="num">Revenue</th><th class="num">Bookings</th></tr></thead>
            <tbody>
                @foreach ($report['series'] as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td class="num">{{ number_format($row['revenue'], 2) }}</td>
                        <td class="num">{{ $row['bookings'] }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td>Grand total</td>
                    <td class="num">{{ number_format(array_sum(array_column($report['series'], 'revenue')), 2) }}</td>
                    <td class="num">{{ array_sum(array_column($report['series'], 'bookings')) }}</td>
                </tr>
            </tbody>
        @endif
    </table>

    <h2>Sales by payment method</h2>
    @if (count($report['salesByMethod']) === 0)
        <p class="empty">No sales in this period.</p>
    @else
        <table>
            <thead><tr><th>Method</th><th class="num">Total</th></tr></thead>
            <tbody>
                @foreach ($report['salesByMethod'] as $row)
                    <tr><td>{{ $row['method'] }}</td><td class="num">{{ number_format($row['total'], 2) }}</td></tr>
                @endforeach
                <tr class="total"><td>Grand total</td><td class="num">{{ number_format(array_sum(array_column($report['salesByMethod'], 'total')), 2) }}</td></tr>
            </tbody>
        </table>
    @endif

    @if ($scope === 'hotel')
        <h2>Occupancy</h2>
        <table>
            <thead><tr><th>Date</th><th class="num">Occupancy</th><th class="num">Occupied rooms</th></tr></thead>
            <tbody>
                @foreach ($report['occupancySeries'] as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td class="num">{{ $row['occupancy'] }}%</td>
                        <td class="num">{{ $row['occupiedRooms'] }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td>Grand total</td><td class="num">—</td><td class="num">{{ array_sum(array_column($report['occupancySeries'], 'occupiedRooms')) }}</td></tr>
            </tbody>
        </table>

        <h2>Bookings by status</h2>
        <table>
            <thead><tr><th>Status</th><th class="num">Count</th></tr></thead>
            <tbody>
                @foreach ($report['bookingsByStatus'] as $row)
                    <tr><td>{{ $row['status'] }}</td><td class="num">{{ $row['count'] }}</td></tr>
                @endforeach
                <tr class="total"><td>Grand total</td><td class="num">{{ array_sum(array_column($report['bookingsByStatus'], 'count')) }}</td></tr>
            </tbody>
        </table>

        <h2>Bookings by source</h2>
        @if (count($report['bookingsBySource']) === 0)
            <p class="empty">No bookings in this period.</p>
        @else
            <table>
                <thead><tr><th>Source</th><th class="num">Count</th><th class="num">Revenue</th></tr></thead>
                <tbody>
                    @foreach ($report['bookingsBySource'] as $row)
                        <tr>
                            <td>{{ $row['source'] }}</td>
                            <td class="num">{{ $row['count'] }}</td>
                            <td class="num">{{ number_format($row['revenue'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Grand total</td>
                        <td class="num">{{ array_sum(array_column($report['bookingsBySource'], 'count')) }}</td>
                        <td class="num">{{ number_format(array_sum(array_column($report['bookingsBySource'], 'revenue')), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif

        <h2>Sales by guest</h2>
        @if (count($report['salesByGuest']) === 0)
            <p class="empty">No guest sales in this period.</p>
        @else
            <table>
                <thead><tr><th>Guest</th><th>Email</th><th class="num">Bookings</th><th class="num">Revenue</th></tr></thead>
                <tbody>
                    @foreach ($report['salesByGuest'] as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['email'] }}</td>
                            <td class="num">{{ $row['bookings'] }}</td>
                            <td class="num">{{ number_format($row['total'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Grand total</td><td></td>
                        <td class="num">{{ array_sum(array_column($report['salesByGuest'], 'bookings')) }}</td>
                        <td class="num">{{ number_format(array_sum(array_column($report['salesByGuest'], 'total')), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif

        <h2>Sales by room</h2>
        @if (count($report['salesByRoom']) === 0)
            <p class="empty">No room sales in this period.</p>
        @else
            <table>
                <thead><tr><th>Room</th><th>Category</th><th class="num">Bookings</th><th class="num">Revenue</th></tr></thead>
                <tbody>
                    @foreach ($report['salesByRoom'] as $row)
                        <tr>
                            <td>{{ $row['room'] }}</td>
                            <td>{{ $row['category'] }}</td>
                            <td class="num">{{ $row['bookings'] }}</td>
                            <td class="num">{{ number_format($row['total'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Grand total</td><td></td>
                        <td class="num">{{ array_sum(array_column($report['salesByRoom'], 'bookings')) }}</td>
                        <td class="num">{{ number_format(array_sum(array_column($report['salesByRoom'], 'total')), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif

        <h2>Sales by room category</h2>
        @if (count($report['salesByRoomCategory']) === 0)
            <p class="empty">No room category sales in this period.</p>
        @else
            <table>
                <thead><tr><th>Category</th><th class="num">Rooms</th><th class="num">Bookings</th><th class="num">Revenue</th></tr></thead>
                <tbody>
                    @foreach ($report['salesByRoomCategory'] as $row)
                        <tr>
                            <td>{{ $row['category'] }}</td>
                            <td class="num">{{ $row['rooms'] }}</td>
                            <td class="num">{{ $row['bookings'] }}</td>
                            <td class="num">{{ number_format($row['total'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Grand total</td>
                        <td class="num">{{ array_sum(array_column($report['salesByRoomCategory'], 'rooms')) }}</td>
                        <td class="num">{{ array_sum(array_column($report['salesByRoomCategory'], 'bookings')) }}</td>
                        <td class="num">{{ number_format(array_sum(array_column($report['salesByRoomCategory'], 'total')), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif
    @else
        <h2>Sales by customer</h2>
        @if (count($report['salesByCustomer']) === 0)
            <p class="empty">No customer sales in this period.</p>
        @else
            <table>
                <thead><tr><th>Customer</th><th>Email</th><th class="num">Orders</th><th class="num">Revenue</th></tr></thead>
                <tbody>
                    @foreach ($report['salesByCustomer'] as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['email'] }}</td>
                            <td class="num">{{ $row['orders'] }}</td>
                            <td class="num">{{ number_format($row['total'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Grand total</td><td></td>
                        <td class="num">{{ array_sum(array_column($report['salesByCustomer'], 'orders')) }}</td>
                        <td class="num">{{ number_format(array_sum(array_column($report['salesByCustomer'], 'total')), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif

        <h2>Sales by items</h2>
        @if (count($report['salesByItems']) === 0)
            <p class="empty">No restaurant sales in this period.</p>
        @else
            <table>
                <thead><tr><th>Item</th><th>Category</th><th class="num">Qty</th><th class="num">Revenue</th></tr></thead>
                <tbody>
                    @foreach ($report['salesByItems'] as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['category'] }}</td>
                            <td class="num">{{ $row['qty'] }}</td>
                            <td class="num">{{ number_format($row['total'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Grand total</td><td></td>
                        <td class="num">{{ array_sum(array_column($report['salesByItems'], 'qty')) }}</td>
                        <td class="num">{{ number_format(array_sum(array_column($report['salesByItems'], 'total')), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif

        <h2>Restaurant sales by category</h2>
        @if (count($report['restaurantSalesByCategory']) === 0)
            <p class="empty">No category sales in this period.</p>
        @else
            <table>
                <thead><tr><th>Category</th><th class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($report['restaurantSalesByCategory'] as $row)
                        <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['total'], 2) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Grand total</td><td class="num">{{ number_format(array_sum(array_column($report['restaurantSalesByCategory'], 'total')), 2) }}</td></tr>
                </tbody>
            </table>
        @endif

        <h2>Restaurant sales by channel</h2>
        @if (count($report['restaurantSalesByChannel']) === 0)
            <p class="empty">No channel sales in this period.</p>
        @else
            <table>
                <thead><tr><th>Channel</th><th class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($report['restaurantSalesByChannel'] as $row)
                        <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['total'], 2) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Grand total</td><td class="num">{{ number_format(array_sum(array_column($report['restaurantSalesByChannel'], 'total')), 2) }}</td></tr>
                </tbody>
            </table>
        @endif
    @endif

    <p class="footer">Generated by {{ config('app.name') }} &middot; {{ $hotel?->name ?? 'Hotel' }}</p>
</body>
</html>
