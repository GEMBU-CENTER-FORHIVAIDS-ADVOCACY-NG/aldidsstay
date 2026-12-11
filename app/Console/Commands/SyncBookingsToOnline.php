<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SyncBookingsToOnline extends Command
{
    protected $signature = 'sync:push {--hotel= : Hotel slug to push (default: all local hotels)}';

    protected $description = 'Push locally-created bookings (walk-ins on the offline copy) up to the hosted copy so rooms show as taken online';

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
            // Locally-created bookings only: never pulled from online
            // (synced_from_online_at), and either never pushed or changed
            // since the last successful push.
            $candidates = Booking::withoutHotelScope()
                ->with(['room', 'guest', 'user', 'payments'])
                ->where('team_id', $hotel->id)
                ->whereNull('synced_from_online_at')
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

                $response = Http::timeout(30)
                    ->retry(1, 250, throw: false)
                    ->withHeader('X-Api-Key', $apiKey)
                    ->acceptJson()
                    ->post("{$baseUrl}/admin/hotels/{$hotel->slug}/bookings", $this->payload($booking));

                if ($response->failed()) {
                    $this->warn("  booking {$booking->reference}: push failed (HTTP {$response->status()}) ".($response->json('message') ?? ''));

                    continue;
                }

                // Raw update so updated_at is untouched (candidate check
                // compares updated_at against pushed_online_at).
                DB::table('bookings')->where('id', $booking->id)
                    ->update(['pushed_online_at' => now()]);

                $pushed++;
            }

            $this->info("{$hotel->slug}: pushed {$pushed} booking(s) online");
        } finally {
            hotelContext()->clear();
        }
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
