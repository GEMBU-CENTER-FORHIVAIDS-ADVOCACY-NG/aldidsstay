<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Booking;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RoomType;
use App\Models\Team;

trait ResolvesApiHotel
{
    protected function hotel(): Team
    {
        $hotel = currentHotel();

        abort_unless($hotel !== null && $hotel->isPublic(), 404, 'Hotel not found.');

        return $hotel;
    }

    /** @return array<string, mixed> */
    protected function hotelData(Team $hotel): array
    {
        return [
            'id' => $hotel->id,
            'name' => $hotel->name,
            'slug' => $hotel->slug,
            'description' => $hotel->description,
            'address' => $hotel->address,
            'city' => $hotel->city,
            'state' => $hotel->state,
            'country' => $hotel->country,
            'phone' => $hotel->phone,
            'email' => $hotel->email,
            'website' => $hotel->website,
            'star_rating' => $hotel->star_rating,
            'currency' => $hotel->currency,
            'timezone' => $hotel->timezone,
            'check_in_time' => $hotel->check_in_time ? substr((string) $hotel->check_in_time, 0, 5) : null,
            'check_out_time' => $hotel->check_out_time ? substr((string) $hotel->check_out_time, 0, 5) : null,
            'logo_url' => $hotel->logoUrl(),
            'cover_url' => $hotel->coverUrl(),
        ];
    }

    /** @return array<string, mixed> */
    protected function roomTypeData(RoomType $type): array
    {
        return [
            'id' => $type->id,
            'name' => $type->name,
            'slug' => $type->slug,
            'description' => $type->description,
            'base_price' => (float) $type->base_price,
            'capacity' => $type->capacity,
            'bed_type' => $type->bed_type,
            'size' => $type->size,
            'amenities' => $type->amenities ?? [],
            'images' => $type->images->map(fn ($image) => [
                'id' => $image->id,
                'url' => $image->url(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function menuItemData(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'category_id' => $item->category_id,
            'name' => $item->name,
            'slug' => $item->slug,
            'description' => $item->description,
            'price' => (float) $item->price,
            'image_url' => $item->imageUrl(),
            'is_available' => $item->is_available,
            'is_featured' => $item->is_featured,
            'dietary_tags' => $item->dietary_tags ?? [],
            'preparation_time' => $item->preparation_time,
            'station' => $item->station?->value ?? 'kitchen',
        ];
    }

    /** @return array<string, mixed> */
    protected function bookingData(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'status_label' => $booking->status->label(),
            'check_in' => $booking->check_in?->toDateString(),
            'check_out' => $booking->check_out?->toDateString(),
            'nights' => $booking->nights(),
            'adults' => $booking->adults,
            'children' => $booking->children,
            'room' => $booking->room !== null ? [
                'id' => $booking->room->id,
                'number' => $booking->room->number,
                'floor' => $booking->room->floor,
            ] : null,
            'room_type' => $booking->room?->roomType?->name,
            'guest' => [
                'name' => $booking->guest?->full_name ?? $booking->user?->name ?? 'Guest',
                'email' => $booking->guest?->email ?? $booking->user?->email,
                'phone' => $booking->guest?->phone ?? $booking->user?->phone,
            ],
            'subtotal' => (float) $booking->subtotal,
            'discount' => (float) $booking->discount,
            'promo_code' => $booking->promo_code,
            'tax' => (float) $booking->tax,
            'service_charge' => (float) $booking->service_charge,
            'total' => (float) $booking->total,
            'deposit_paid' => (float) $booking->deposit_paid,
            'outstanding' => $booking->outstandingAmount(),
            'notes' => $booking->notes,
            'source' => $booking->source?->value,
            'created_at' => $booking->created_at?->toIso8601String(),
            'updated_at' => $booking->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    protected function orderData(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'type' => $order->type->value,
            'type_label' => $order->type->label(),
            'channel' => $order->channel->value,
            'table' => $order->table?->name,
            'guest' => [
                'name' => $order->guest?->full_name ?? $order->user?->name,
                'email' => $order->guest?->email ?? $order->user?->email,
                'phone' => $order->guest?->phone ?? $order->user?->phone,
            ],
            'booking_reference' => $order->booking?->reference,
            'items' => $order->items->map(fn ($item) => [
                'menu_item_id' => $item->menu_item_id,
                'name' => $item->menuItem?->name ?? 'Menu item',
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'notes' => $item->notes,
                'total' => round($item->quantity * (float) $item->unit_price, 2),
            ])->values()->all(),
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount,
            'tax' => (float) $order->tax,
            'service_charge' => (float) $order->service_charge,
            'tip' => (float) $order->tip,
            'total' => (float) $order->total,
            'paid' => $order->paidAmount(),
            'outstanding' => $order->outstandingAmount(),
            'notes' => $order->notes,
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }

    protected function emailMatchesBooking(Booking $booking, ?string $email): bool
    {
        if ($email === null || $email === '') {
            return false;
        }

        $email = strtolower(trim($email));

        return strtolower((string) ($booking->guest?->email ?? '')) === $email
            || strtolower((string) ($booking->user?->email ?? '')) === $email;
    }

    protected function emailMatchesOrder(Order $order, ?string $email): bool
    {
        if ($email === null || $email === '') {
            return false;
        }

        $email = strtolower(trim($email));

        return strtolower((string) ($order->guest?->email ?? '')) === $email
            || strtolower((string) ($order->user?->email ?? '')) === $email;
    }
}
