<?php

namespace App\Console\Commands;

use App\Enums\MenuStation;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\Room;
use App\Models\RoomRateOverride;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SyncFromOnline extends Command
{
    protected $signature = 'sync:online {--hotel= : Hotel slug to sync (default: all local hotels)} {--full : Ignore the last-sync watermark and refetch everything}';

    protected $description = 'Pull bookings and orders from the hosted AldidsStay copy (admin API) into this local copy';

    public function handle(): int
    {
        $baseUrl = rtrim((string) config('services.aldidsstay_sync.base_url', ''), '/');
        $apiKey = (string) config('services.aldidsstay_sync.api_key', '');

        if ($baseUrl === '' || $apiKey === '') {
            $this->warn('ONLINE_API_BASE_URL / ONLINE_API_KEY are not configured — skipping sync.');

            return self::SUCCESS;
        }

        $hotels = Team::query()
            ->where('is_personal', false)
            ->when($this->option('hotel'), fn ($q, string $slug) => $q->where('slug', $slug))
            ->get();

        if ($hotels->isEmpty()) {
            $this->warn('No matching local hotels found.');

            return self::SUCCESS;
        }

        foreach ($hotels as $hotel) {
            $this->syncHotel($hotel, $baseUrl, $apiKey);
        }

        return self::SUCCESS;
    }

    private function syncHotel(Team $hotel, string $baseUrl, string $apiKey): void
    {
        hotelContext()->set($hotel);

        $watermarkKey = 'api_sync.'.$hotel->slug.'.last_synced_at';
        $since = $this->option('full') ? null : Setting::get($watermarkKey);
        $maxUpdatedAt = null;

        // Catalog first: bookings/orders reference rooms, tables, menu items
        // by human keys (room number, item name) that must exist locally.
        $this->syncRooms($hotel, $baseUrl, $apiKey);
        $this->syncMenu($hotel, $baseUrl, $apiKey);
        $this->syncRates($hotel, $baseUrl, $apiKey);

        $bookingStats = [0, 0, 0]; // created, updated, skipped
        $orderStats = [0, 0, 0];

        foreach ($this->fetchPages($baseUrl, $apiKey, "/admin/hotels/{$hotel->slug}/bookings", $since) as $booking) {
            $result = $this->syncBooking($hotel, $booking);
            $bookingStats[$result]++;
            $maxUpdatedAt = $this->max($maxUpdatedAt, $booking['updated_at'] ?? null);
        }

        foreach ($this->fetchPages($baseUrl, $apiKey, "/admin/hotels/{$hotel->slug}/orders", $since) as $order) {
            $result = $this->syncOrder($hotel, $order);
            $orderStats[$result]++;
            $maxUpdatedAt = $this->max($maxUpdatedAt, $order['updated_at'] ?? null);
        }

        if ($maxUpdatedAt !== null) {
            Setting::put($watermarkKey, $maxUpdatedAt);
        }

        $this->info(sprintf(
            '%s: bookings +%d ~%d skipped %d | orders +%d ~%d skipped %d',
            $hotel->slug,
            $bookingStats[0], $bookingStats[1], $bookingStats[2],
            $orderStats[0], $orderStats[1], $orderStats[2],
        ));

        hotelContext()->clear();
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function fetchPages(string $baseUrl, string $apiKey, string $path, ?string $since): iterable
    {
        $page = 1;

        do {
            $query = array_filter([
                'per_page' => 100,
                'page' => $page,
                'updated_since' => $since,
            ], fn ($value) => $value !== null && $value !== '');

            try {
                $response = Http::timeout(60)
                    ->retry(2, 250, throw: false)
                    ->withHeader('X-Api-Key', $apiKey)
                    ->acceptJson()
                    ->get($baseUrl.$path, $query);
            } catch (\Throwable $exception) {
                // Transport failures (reset/timeout) are not covered by
                // retry(throw: false) — warn and stop this endpoint.
                $this->error("Sync request failed for {$path} (page {$page}): {$exception->getMessage()}");

                return;
            }

            if ($response->failed()) {
                $this->error("Sync request failed for {$path} (page {$page}): HTTP {$response->status()}");

                return;
            }

            $lastPage = (int) $response->json('meta.last_page', 1);

            foreach ($response->json('data', []) as $row) {
                yield $row;
            }

            $page++;
        } while ($page <= $lastPage);
    }

    private function syncRooms(Team $hotel, string $baseUrl, string $apiKey): void
    {
        foreach ($this->fetchPages($baseUrl, $apiKey, "/admin/hotels/{$hotel->slug}/rooms", null) as $typeData) {
            $type = RoomType::withoutHotelScope()
                ->where('team_id', $hotel->id)
                ->where('slug', $typeData['slug'])
                ->first();

            $attributes = [
                'name' => $typeData['name'],
                'description' => $typeData['description'] ?? null,
                'base_price' => $typeData['base_price'] ?? 0,
                'capacity' => $typeData['capacity'] ?? 1,
                'bed_type' => $typeData['bed_type'] ?? null,
                'size' => $typeData['size'] ?? null,
                'amenities' => $typeData['amenities'] ?? [],
                'is_active' => $typeData['is_active'] ?? true,
                'synced_from_online_at' => now(),
                'pushed_online_at' => now(),
            ];

            if ($type === null) {
                $type = RoomType::create(['team_id' => $hotel->id, 'slug' => $typeData['slug'], ...$attributes]);
            } else {
                $type->forceFill($attributes)->save();
            }

            foreach ($typeData['rooms'] ?? [] as $roomData) {
                $room = Room::withoutHotelScope()
                    ->where('team_id', $hotel->id)
                    ->where('number', $roomData['number'])
                    ->first();

                if ($room === null) {
                    Room::create([
                        'team_id' => $hotel->id,
                        'room_type_id' => $type->id,
                        'number' => $roomData['number'],
                        'floor' => $roomData['floor'] ?? null,
                        'status' => $roomData['status'] ?? 'available',
                        'synced_from_online_at' => now(),
                        'pushed_online_at' => now(),
                    ]);
                } else {
                    $room->forceFill([
                        'room_type_id' => $type->id,
                        'floor' => $roomData['floor'] ?? $room->floor,
                        'status' => $roomData['status'] ?? $room->status,
                        'synced_from_online_at' => now(),
                        'pushed_online_at' => now(),
                    ])->save();
                }
            }
        }
    }

    private function syncRates(Team $hotel, string $baseUrl, string $apiKey): void
    {
        foreach ($this->fetchPages($baseUrl, $apiKey, "/admin/hotels/{$hotel->slug}/rates", null) as $rateData) {
            $type = RoomType::query()->where('slug', $rateData['room_type_slug'] ?? '')->first();

            if ($type === null) {
                $this->warn("  rate for {$rateData['room_type_slug']}: room type not found locally — skipped");

                continue;
            }

            $attributes = [
                'ends_on' => $rateData['ends_on'] ?? null,
                'nightly_rate' => $rateData['nightly_rate'] ?? 0,
                'label' => $rateData['label'] ?? null,
                'synced_from_online_at' => now(),
                'pushed_online_at' => now(),
            ];

            $rate = RoomRateOverride::withoutHotelScope()
                ->where('team_id', $hotel->id)
                ->where('room_type_id', $type->id)
                ->whereDate('starts_on', $rateData['starts_on'] ?? '')
                ->first();

            if ($rate === null) {
                RoomRateOverride::create([
                    'team_id' => $hotel->id,
                    'room_type_id' => $type->id,
                    'starts_on' => $rateData['starts_on'],
                    ...$attributes,
                ]);
            } else {
                $rate->forceFill($attributes)->save();
            }
        }
    }

    private function syncMenu(Team $hotel, string $baseUrl, string $apiKey): void
    {
        // Match categories/items by (normalized) name first, slug as
        // fallback. Slugs alone are NOT stable identifiers here: seeded
        // slugs carry random/uniquified suffixes (e.g. "breakfast-977922")
        // and the slug trait re-uniquifies on create, so a slug-only lookup
        // misses every run and re-inserts a fresh copy each sync.
        $categoriesByName = MenuCategory::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->get()
            ->keyBy(fn (MenuCategory $category) => mb_strtolower(trim($category->name)));

        foreach ($this->fetchPages($baseUrl, $apiKey, "/admin/hotels/{$hotel->slug}/menu", null) as $itemData) {
            $category = null;

            if (! empty($itemData['category'])) {
                $categoryNameKey = mb_strtolower(trim((string) $itemData['category']));
                $categorySlug = Str::slug($itemData['category']);

                $category = $categoriesByName->get($categoryNameKey);

                if ($category === null) {
                    $category = MenuCategory::withoutHotelScope()
                        ->where('team_id', $hotel->id)
                        ->where('slug', $categorySlug)
                        ->first();

                    if ($category !== null && $category->name !== $itemData['category']) {
                        $category->forceFill(['name' => $itemData['category']])->save();
                        $categoriesByName->forget(mb_strtolower(trim($category->name)));
                    }
                }

                if ($category === null) {
                    $category = MenuCategory::create([
                        'team_id' => $hotel->id,
                        'name' => $itemData['category'],
                        'slug' => $categorySlug,
                        'sort_order' => 0,
                        'is_active' => true,
                    ]);
                }

                $categoriesByName->put($categoryNameKey, $category);
            }

            $slug = Str::slug($itemData['slug'] ?? $itemData['name']);
            $itemNameKey = mb_strtolower(trim((string) ($itemData['name'] ?? '')));
            $item = MenuItem::withoutHotelScope()
                ->where('team_id', $hotel->id)
                ->whereRaw('LOWER(TRIM(name)) = ?', [$itemNameKey])
                ->first()
                ?? MenuItem::withoutHotelScope()
                    ->where('team_id', $hotel->id)
                    ->where('slug', $slug)
                    ->first();

            $attributes = [
                'category_id' => $category?->id,
                'name' => $itemData['name'],
                'description' => $itemData['description'] ?? null,
                'price' => $itemData['price'] ?? 0,
                'is_available' => $itemData['is_available'] ?? true,
                'is_featured' => $itemData['is_featured'] ?? false,
                'dietary_tags' => $itemData['dietary_tags'] ?? [],
                'preparation_time' => $itemData['preparation_time'] ?? null,
                'station' => MenuStation::tryFrom((string) ($itemData['station'] ?? 'kitchen')) ?? MenuStation::Kitchen,
                'barcode' => $itemData['barcode'] ?? null,
            ];

            if ($item === null) {
                MenuItem::create(['team_id' => $hotel->id, 'slug' => $slug, ...$attributes]);
            } else {
                $item->forceFill($attributes)->save();
            }
        }
    }

    /** @return int 0 created, 1 updated, 2 skipped */
    private function syncBooking(Team $hotel, array $data): int
    {
        $roomNumber = $data['room']['number'] ?? null;
        $room = $roomNumber !== null
            ? Room::query()->where('number', $roomNumber)->first()
            : null;

        if ($room === null) {
            $this->warn("  booking {$data['reference']}: room {$roomNumber} not found locally — skipped");

            return 2;
        }

        $guest = $this->resolveGuest($hotel, $data['guest'] ?? []);

        $attributes = [
            'guest_id' => $guest?->id,
            'user_id' => null,
            'room_id' => $room->id,
            'check_in' => $data['check_in'] ?? null,
            'check_out' => $data['check_out'] ?? null,
            'adults' => $data['adults'] ?? 1,
            'children' => $data['children'] ?? 0,
            'subtotal' => $data['subtotal'] ?? 0,
            'discount' => $data['discount'] ?? 0,
            'promo_code' => $data['promo_code'] ?? null,
            'tax' => $data['tax'] ?? 0,
            'service_charge' => $data['service_charge'] ?? 0,
            'total' => $data['total'] ?? 0,
            'deposit_paid' => $data['deposit_paid'] ?? 0,
            'status' => $data['status'] ?? 'pending',
            'source' => $data['source'] ?? 'online',
            'notes' => $data['notes'] ?? null,
            // Pulled records are online-owned: never push them back.
            // pushed_online_at is also stamped so a later local edit
            // (updated_at beyond both markers) becomes pushable again.
            'synced_from_online_at' => now(),
            'pushed_online_at' => now(),
        ];

        $booking = Booking::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('reference', $data['reference'])
            ->first();

        $created = $booking === null;

        if ($created) {
            $booking = Booking::create(['team_id' => $hotel->id, 'reference' => $data['reference'], ...$attributes]);
        } else {
            $booking->forceFill($attributes)->save();
        }

        $this->syncPayments($hotel, $booking, $data['payments'] ?? []);

        return $created ? 0 : 1;
    }

    /** @return int 0 created, 1 updated, 2 skipped */
    private function syncOrder(Team $hotel, array $data): int
    {
        $guest = $this->resolveGuest($hotel, $data['guest'] ?? $data['customer'] ?? []);

        $table = null;
        if (! empty($data['table'])) {
            $table = RestaurantTable::query()->where('name', $data['table'])->first();
        }

        $booking = null;
        if (! empty($data['booking_reference'])) {
            $booking = Booking::query()->where('reference', $data['booking_reference'])->first();
        }

        $attributes = [
            'guest_id' => $guest?->id,
            'customer_id' => null,
            'user_id' => null,
            'booking_id' => $booking?->id,
            'restaurant_table_id' => $table?->id,
            'type' => $data['type'] ?? 'takeaway',
            'channel' => $data['channel'] ?? 'online',
            'status' => $data['status'] ?? 'pending',
            'subtotal' => $data['subtotal'] ?? 0,
            'discount' => $data['discount'] ?? 0,
            'tax' => $data['tax'] ?? 0,
            'service_charge' => $data['service_charge'] ?? 0,
            'tip' => $data['tip'] ?? 0,
            'total' => $data['total'] ?? 0,
            'notes' => $data['notes'] ?? null,
            'waiter_id' => null,
            'cashier_id' => null,
            'shift_id' => null,
            'synced_from_online_at' => now(),
            'pushed_online_at' => now(),
        ];

        $order = Order::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('order_number', $data['order_number'])
            ->first();

        $created = $order === null;

        if ($created) {
            $order = Order::create(['team_id' => $hotel->id, 'order_number' => $data['order_number'], ...$attributes]);
        } else {
            $order->forceFill($attributes)->save();
            $order->items()->delete();
        }

        foreach ($data['items'] ?? [] as $item) {
            $menuItem = MenuItem::query()
                ->where('name', $item['name'] ?? '')
                ->first();

            if ($menuItem === null) {
                $this->warn("  order {$data['order_number']}: menu item '{$item['name']}' not found locally — item skipped");

                continue;
            }

            $order->items()->create([
                'team_id' => $hotel->id,
                'menu_item_id' => $menuItem->id,
                'quantity' => $item['quantity'] ?? 1,
                'unit_price' => $item['unit_price'] ?? $menuItem->price,
                'notes' => $item['notes'] ?? null,
            ]);
        }

        $this->syncPayments($hotel, $order, $data['payments'] ?? []);

        return $created ? 0 : 1;
    }

    /** @param  array<int, array<string, mixed>>  $payments */
    private function syncPayments(Team $hotel, Booking|Order $payable, array $payments): void
    {
        foreach ($payments as $paymentData) {
            if (empty($paymentData['reference'])) {
                continue;
            }

            Payment::withoutHotelScope()->updateOrCreate(
                ['team_id' => $hotel->id, 'reference' => $paymentData['reference']],
                [
                    'payable_type' => $payable->getMorphClass(),
                    'payable_id' => $payable->id,
                    'provider' => $paymentData['provider'] ?? 'other',
                    'gateway_reference' => $paymentData['gateway_reference'] ?? null,
                    'amount' => $paymentData['amount'] ?? 0,
                    'fee' => $paymentData['fee'] ?? 0,
                    'currency' => $paymentData['currency'] ?? $hotel->currency,
                    'status' => $paymentData['status'] ?? 'pending',
                    'channel' => 'online',
                    'paid_at' => $paymentData['paid_at'] ?? null,
                ],
            );
        }
    }

    /** @param  array<string, mixed>  $guestData */
    private function resolveGuest(Team $hotel, array $guestData): ?Guest
    {
        $email = $guestData['email'] ?? null;
        $phone = $guestData['phone'] ?? null;
        $name = $guestData['name'] ?? $guestData['full_name'] ?? null;

        if (blank($email) && blank($phone)) {
            return null;
        }

        $query = Guest::query();
        if ($email) {
            $query->where('email', $email);
        } else {
            $query->where('phone', $phone);
        }

        $guest = $query->first();

        if ($guest !== null) {
            return $guest;
        }

        return Guest::create([
            'team_id' => $hotel->id,
            'full_name' => $name ?: 'Guest',
            'email' => $email,
            'phone' => $phone,
        ]);
    }

    private function max(?string $current, mixed $candidate): ?string
    {
        if (! is_string($candidate) || $candidate === '') {
            return $current;
        }

        return $current === null || $candidate > $current ? $candidate : $current;
    }
}
