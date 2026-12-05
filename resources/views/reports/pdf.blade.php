<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Hotel report</title>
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
    <h1>{{ $hotel?->name ?? 'Hotel' }}</h1>
    <p class="meta muted">
        Hotel report &middot; {{ $since }} to {{ $until }} ({{ $days }} days)
        &middot; Generated {{ now()->toDateTimeString() }}
    </p>

    <h2>Summary</h2>
    <table class="summary">
        <tr><td>Revenue</td><td class="num">NGN {{ number_format($data['metrics']['revenue'], 2) }}</td></tr>
        <tr><td>Occupancy now</td><td class="num">{{ $data['metrics']['occupancyPercent'] }}%</td></tr>
        <tr><td>Bookings</td><td class="num">{{ $data['metrics']['bookings'] }}</td></tr>
        <tr><td>Orders</td><td class="num">{{ $data['metrics']['orders'] }}</td></tr>
        <tr><td>Room charges</td><td class="num">NGN {{ number_format($data['metrics']['roomCharges'], 2) }}</td></tr>
    </table>

    <h2>Daily revenue</h2>
    <table>
        <thead><tr><th>Date</th><th class="num">Revenue</th><th class="num">Orders</th></tr></thead>
        <tbody>
            @foreach ($data['series'] as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td class="num">{{ number_format($row['revenue'], 2) }}</td>
                    <td class="num">{{ $row['orders'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Occupancy</h2>
    <table>
        <thead><tr><th>Date</th><th class="num">Occupancy</th><th class="num">Occupied rooms</th></tr></thead>
        <tbody>
            @foreach ($data['occupancySeries'] as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td class="num">{{ $row['occupancy'] }}%</td>
                    <td class="num">{{ $row['occupiedRooms'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Bookings by status</h2>
    <table>
        <thead><tr><th>Status</th><th class="num">Count</th></tr></thead>
        <tbody>
            @foreach ($data['bookingsByStatus'] as $row)
                <tr><td>{{ $row['status'] }}</td><td class="num">{{ $row['count'] }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h2>Bookings by source</h2>
    @if (count($data['bookingsBySource']) === 0)
        <p class="empty">No bookings in this period.</p>
    @else
        <table>
            <thead><tr><th>Source</th><th class="num">Count</th><th class="num">Revenue</th></tr></thead>
            <tbody>
                @foreach ($data['bookingsBySource'] as $row)
                    <tr>
                        <td>{{ $row['source'] }}</td>
                        <td class="num">{{ $row['count'] }}</td>
                        <td class="num">{{ number_format($row['revenue'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Sales by payment method</h2>
    @if (count($data['salesByMethod']) === 0)
        <p class="empty">No sales in this period.</p>
    @else
        <table>
            <thead><tr><th>Method</th><th class="num">Total</th></tr></thead>
            <tbody>
                @foreach ($data['salesByMethod'] as $row)
                    <tr><td>{{ $row['method'] }}</td><td class="num">{{ number_format($row['total'], 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Today's sales by hour</h2>
    <table>
        <thead><tr><th>Hour</th><th class="num">Total</th></tr></thead>
        <tbody>
            @foreach ($data['salesByHour'] as $row)
                <tr><td>{{ $row['hour'] }}</td><td class="num">{{ number_format($row['total'], 2) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h2>Top menu items</h2>
    @if (count($data['topMenuItems']) === 0)
        <p class="empty">No restaurant sales in this period.</p>
    @else
        <table>
            <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Revenue</th></tr></thead>
            <tbody>
                @foreach ($data['topMenuItems'] as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ $row['qty'] }}</td>
                        <td class="num">{{ number_format($row['total'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Restaurant sales by category</h2>
    @if (count($data['restaurantSalesByCategory']) === 0)
        <p class="empty">No category sales in this period.</p>
    @else
        <table>
            <thead><tr><th>Category</th><th class="num">Total</th></tr></thead>
            <tbody>
                @foreach ($data['restaurantSalesByCategory'] as $row)
                    <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['total'], 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Restaurant sales by channel</h2>
    @if (count($data['restaurantSalesByChannel']) === 0)
        <p class="empty">No channel sales in this period.</p>
    @else
        <table>
            <thead><tr><th>Channel</th><th class="num">Total</th></tr></thead>
            <tbody>
                @foreach ($data['restaurantSalesByChannel'] as $row)
                    <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['total'], 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="footer">Generated by {{ config('app.name') }} &middot; {{ $hotel?->name ?? 'Hotel' }}</p>
</body>
</html>
