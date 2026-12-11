<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 12px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 24px 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; text-align: left; }
        .muted { color: #6b7280; }
        .amount { font-size: 22px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $hotel?->name ?? config('app.name') }}</h1>
    <p class="muted">Payment receipt</p>

    <p class="amount">{{ number_format((float) $payment->amount, 2) }} {{ $payment->currency }}</p>

    <h2>Payment details</h2>
    <table>
        <tr><th>Reference</th><td>{{ $payment->reference }}</td></tr>
        <tr><th>Gateway reference</th><td>{{ $payment->maskedGatewayReference() ?? '—' }}</td></tr>
        <tr><th>Provider</th><td>{{ $payment->provider?->label() ?? '—' }}</td></tr>
        <tr><th>Status</th><td>{{ $payment->status?->label() ?? '—' }}</td></tr>
        <tr><th>Fee</th><td>{{ number_format((float) $payment->fee, 2) }} {{ $payment->currency }}</td></tr>
        <tr><th>Paid at</th><td>{{ $payment->paid_at?->toDayDateTimeString() ?? 'Not paid' }}</td></tr>
        <tr><th>Created at</th><td>{{ $payment->created_at?->toDayDateTimeString() }}</td></tr>
        @if ($payment->payable)
            <tr>
                <th>For</th>
                <td>
                    {{ class_basename($payment->payable_type) }}
                    {{ data_get($payment->payable, 'reference') ?? data_get($payment->payable, 'order_number') ?? '' }}
                </td>
            </tr>
        @endif
    </table>

    @if ($payment->refunds->isNotEmpty())
        <h2>Refunds</h2>
        <table>
            <tr><th>Amount</th><th>Status</th><th>Processed</th></tr>
            @foreach ($payment->refunds as $refund)
                <tr>
                    <td>{{ number_format((float) $refund->amount, 2) }} {{ $payment->currency }}</td>
                    <td>{{ $refund->status?->label() ?? $refund->status }}</td>
                    <td>{{ $refund->processed_at?->toDayDateTimeString() ?? '—' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <p class="muted" style="margin-top: 32px;">Generated {{ now()->toDayDateTimeString() }} · {{ config('app.name') }}</p>
</body>
</html>
