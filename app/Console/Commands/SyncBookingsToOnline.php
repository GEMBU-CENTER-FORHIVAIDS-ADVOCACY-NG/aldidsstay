<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Order;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SyncBookingsToOnline extends Command
{
    protected $signature = 'sync:push {--hotel= : Hotel slug to push (default: all local hotels)}';

    protected $description = 'Push locally-created/changed bookings and orders (walk-ins and POS tickets on the offline copy) up to the hosted copy so rooms show as taken and ticket statuses match online';

    public function handle(): int
    {
        $baseUrl = rtrim((string) config('services.aldidsstay_sync.base_url', ''), '/');
        $apiKey = (string) config('services.aldidsstay_sync.api_key', '');

        if ($baseUrl === '' || $apiKey === '') {
            $this->warn('ONLINE_API_BASE_URL / ONLINE_API_KEY are not configured — skipping push.');

            return self::SUCCESS;
        }

        $hotels = Team::query()
            ->where('is_personal', false)
            ->when($this->option('hotel'), fn ($q, string $slug) => $q->where('slug', $slug))
            ->get();

        foreach ($hotels as $hotel) {
            $this->pushHotel($hotel, $baseUrl, $apiKey);
        }

        return self::SUCCESS;
    }

    private function pushHotel(Team $hotel, string $baseUrl, string $apiKey): void
    {
        hotelContext()->set($hotel);

        try {
            // Pushable = changed locally since both markers: never pulled
            // and never pushed, or edited locally after the last push/pull
            // (e.g. a POS status change). Pulled records get both markers
            // stamped at pull time, so they only re-push after a genuine
            // local edit — and the pull that follows resets both markers.
            $candidates = Booking::withoutHotelScope()
                ->with(['room', 'guest', 'user', 'payments'])
                ->where('team_id', $hotel->id)
                ->where(function ($query): void {
                    $query->whereNull('synced_from_online_at')
                        ->orWhereColumn('updated_at', '>', 'synced_from_online_at');
                })
                ->where(function ($query): void {
                    $query->whereNull('pushed_online_at')
                        ->orWhereColumn('updated_at', '>', 'pushed_online_at');
                })
                ->orderBy('id')
                ->get();

            $pushed = 0;

            foreach ($candidates as $booking) {
                if ($booking->room === null) {
                    $this->warn("  booking {$booking->reference}: no room attached — skipped");

                    continue;
                }

                $response = $this->postPush("{$baseUrl}/admin/hotels/{$hotel->slug}/bookings", $this->payload($booking), $apiKey);

                if ($response === null || $response->failed()) {
                    $this->warn("  booking {$booking->reference}: push failed".($response !== null ? " (HTTP {$response->status()}) ".($response->json('message') ?? '') : ''));

                    continue;
                }

                // Raw update so updated_at is untouched (candidate check
                // compares updated_at against pushed_online_at).
                DB::table('bookings')->where('id', $booking->id)
                    ->update(['pushed_online_at' => now()]);

                $pushed++;
            }

            $orderCandidates = Order::withoutHotelScope()
                ->with(['table', 'guest', 'user', 'booking', 'items.menuItem', 'onlinePayments', 'payments'])
                ->where('team_id', $hotel->id)
                ->where(function ($query): void {
                    $query->whereNull('synced_from_online_at')
                        ->orWhereColumn('updated_at', '>', 'synced_from_online_at');
                })
                ->where(function ($query): void {
                    $query->whereNull('pushed_online_at')
                        ->orWhereColumn('updated_at', '>', 'pushed_online_at');
                })
                ->orderBy('id')
                ->get();

            $pushedOrders = 0;

            foreach ($orderCandidates as $order) {
                $response = $this->postPush("{$baseUrl}/admin/hotels/{$hotel->slug}/orders", $this->orderPayload($order), $apiKey);

                if ($response === null || $response->failed()) {
                    $this->warn("  order {$order->order_number}: push failed".($response !== null ? " (HTTP {$response->status()}) ".($response->json('message') ?? '') : ''));

                    continue;
                }

                DB::table('orders')->where('id', $order->id)
                    ->update(['pushed_online_at' => now()]);

                $pushedOrders++;
            }

            $this->info("{$hotel->slug}: pushed {$pushed} booking(s), {$pushedOrders} order(s) online");
        } finally {
            hotelContext()->clear();
        }
    }

    /**
     * POST a push payload; transport failures (connection reset/timeout)
     * warn and return null instead of aborting the remaining candidates.
     * Note retry(throw: false) only covers HTTP statuses, not transport.
     *
     * @param  array<string, mixed>  $payload
     */
    private function postPush(string $url, array $payload, string $apiKey): ?Response
    {
        try {
            return Http::timeout(30)
                ->retry(1, 250, throw: false)
                ->withHeader('X-Api-Key', $apiKey)
                ->acceptJson()
                ->post($url, $payload);
        } catch (\Throwable $exception) {
            $this->warn('  push request error: '.$exception->getMessage());

            return null;
        }
    }

    /** @return array<string, mixed> */
    private function orderPayload(Order $order): array
    {
        return [
            'order_number' => $order->order_number,
            'status' => $order->status?->value,
            'type' => $order->type?->value,
            'channel' => $order->channel?->value,
            'table' => $order->table?->name,
            'booking_reference' => $order->booking?->reference,
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount,
            'tax' => (float) $order->tax,
            'service_charge' => (float) $order->service_charge,
            'tip' => (float) $order->tip,
            'total' => (float) $order->total,
            'notes' => $order->notes,
            'updated_at' => $order->updated_at?->toIso8601String(),
            'guest' => [
                'name' => $order->guest?->full_name ?? $order->user?->name,
                'email' => $order->guest?->email ?? $order->user?->email,
                'phone' => $order->guest?->phone ?? $order->user?->phone,
                'address' => $order->guest?->address,
                'nationality' => $order->guest?->nationality,
            ],
            'items' => $order->items->map(fn ($item) => [
                'name' => $item->menuItem?->name,
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'notes' => $item->notes,
            ])->filter(fn (array $item) => filled($item['name']))->values()->all(),
            'payments' => $order->onlinePayments->map(fn ($payment) => [
                'reference' => $payment->reference,
                'provider' => $payment->provider?->value,
                'status' => $payment->status?->value,
                'amount' => (float) $payment->amount,
                'fee' => (float) $payment->fee,
                'currency' => $payment->currency,
                'gateway_reference' => $payment->gateway_reference,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ])->values()->all(),
            'offline_payments' => $order->payments->map(fn ($payment) => [
                'reference' => $payment->reference,
                'method' => $payment->method,
                'amount' => (float) $payment->amount,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function payload(Booking $booking): array
    {
        return [
            'reference' => $booking->reference,
            'room_number' => $booking->room?->number,
            'check_in' => $booking->check_in?->toDateString(),
            'check_out' => $booking->check_out?->toDateString(),
            'adults' => $booking->adults,
            'children' => $booking->children,
            'status' => $booking->status?->value,
            'source' => $booking->source?->value ?? 'walk_in',
            'subtotal' => (float) $booking->subtotal,
            'discount' => (float) $booking->discount,
            'promo_code' => $booking->promo_code,
            'tax' => (float) $booking->tax,
            'service_charge' => (float) $booking->service_charge,
            'total' => (float) $booking->total,
            'deposit_paid' => (float) $booking->deposit_paid,
            'notes' => $booking->notes,
            'updated_at' => $booking->updated_at?->toIso8601String(),
            'guest' => [
                'name' => $booking->guest?->full_name ?? $booking->user?->name,
                'email' => $booking->guest?->email ?? $booking->user?->email,
                'phone' => $booking->guest?->phone ?? $booking->user?->phone,
                'address' => $booking->guest?->address,
                'nationality' => $booking->guest?->nationality,
            ],
            'payments' => $booking->payments->map(fn ($payment) => [
                'reference' => $payment->reference,
                'provider' => $payment->provider?->value,
                'status' => $payment->status?->value,
                'amount' => (float) $payment->amount,
                'fee' => (float) $payment->fee,
                'currency' => $payment->currency,
                'gateway_reference' => $payment->gateway_reference,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
