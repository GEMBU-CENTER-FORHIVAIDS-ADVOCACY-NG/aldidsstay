<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\HotelController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\RoomController;
use Illuminate\Support\Facades\Route;

/*
 * Public API v1 — for the guest-facing site hosted separately from the
 * admin panel. Public endpoints are unauthenticated but rate-limited and
 * hotel-scoped by the {hotel} slug; admin read endpoints require the
 * hotel's API key (X-Api-Key, Settings → API).
 */
Route::prefix('v1')->group(function (): void {
    Route::get('/', function () {
        return response()->json([
            'name' => 'AldidsStay API',
            'version' => 'v1',
            'description' => 'Public guest API for hotel browsing, room booking, restaurant ordering and reservations. Admin data endpoints require a per-hotel X-Api-Key (Settings → API access).',
            'endpoints' => [
                'hotels' => url('/api/v1/hotels'),
                'hotel' => url('/api/v1/hotels/{slug}'),
                'rooms' => url('/api/v1/hotels/{slug}/rooms'),
                'availability' => url('/api/v1/hotels/{slug}/availability'),
                'bookings' => url('/api/v1/hotels/{slug}/bookings'),
                'menu' => url('/api/v1/hotels/{slug}/menu'),
                'orders' => url('/api/v1/hotels/{slug}/orders'),
                'reservations' => url('/api/v1/hotels/{slug}/reservations'),
                'admin_summary' => url('/api/v1/admin/hotels/{slug}/summary'),
            ],
        ]);
    })->name('api.v1.index');

    Route::get('hotels', [HotelController::class, 'index'])->name('api.v1.hotels.index');
    Route::get('hotels/{hotel}/gallery', [HotelController::class, 'gallery'])->name('api.v1.hotels.gallery');
    Route::get('hotels/{hotel}/reviews', [HotelController::class, 'reviews'])->name('api.v1.hotels.reviews');
    Route::post('hotels/{hotel}/contact', [HotelController::class, 'contactStore'])
        ->middleware('throttle:10,1')
        ->name('api.v1.hotels.contact.store');

    Route::get('hotels/{hotel}', [HotelController::class, 'show'])->name('api.v1.hotels.show');

    Route::get('hotels/{hotel}/rooms', [RoomController::class, 'index'])->name('api.v1.rooms.index');
    Route::get('hotels/{hotel}/rooms/{roomSlug}', [RoomController::class, 'show'])->name('api.v1.rooms.show');
    Route::get('hotels/{hotel}/availability', [RoomController::class, 'availability'])->name('api.v1.rooms.availability');

    Route::post('hotels/{hotel}/bookings', [BookingController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('api.v1.bookings.store');
    Route::get('hotels/{hotel}/bookings/{reference}', [BookingController::class, 'show'])->name('api.v1.bookings.show');
    Route::post('hotels/{hotel}/bookings/{reference}/cancel', [BookingController::class, 'cancel'])
        ->middleware('throttle:10,1')
        ->name('api.v1.bookings.cancel');
    Route::post('hotels/{hotel}/bookings/{reference}/pay-initialize', [BookingController::class, 'payInitialize'])
        ->middleware('throttle:10,1')
        ->name('api.v1.bookings.pay-initialize');

    Route::get('hotels/{hotel}/menu', [MenuController::class, 'index'])->name('api.v1.menu.index');
    Route::get('hotels/{hotel}/restaurant/tables', [MenuController::class, 'tables'])->name('api.v1.restaurant.tables');

    Route::post('hotels/{hotel}/orders', [OrderController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('api.v1.orders.store');
    Route::get('hotels/{hotel}/orders/{orderNumber}', [OrderController::class, 'show'])->name('api.v1.orders.show');
    Route::post('hotels/{hotel}/orders/{orderNumber}/pay-initialize', [OrderController::class, 'payInitialize'])
        ->middleware('throttle:10,1')
        ->name('api.v1.orders.pay-initialize');

    Route::post('hotels/{hotel}/reservations', [ReservationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('api.v1.reservations.store');

    Route::middleware('hotel.api.key')->prefix('admin')->group(function (): void {
        Route::get('hotels/{hotel}/bookings', [AdminController::class, 'bookings'])->name('api.v1.admin.bookings');
        Route::post('hotels/{hotel}/bookings', [AdminController::class, 'storeBooking'])->name('api.v1.admin.bookings.store');
        Route::get('hotels/{hotel}/orders', [AdminController::class, 'orders'])->name('api.v1.admin.orders');
        Route::post('hotels/{hotel}/orders', [AdminController::class, 'storeOrder'])->name('api.v1.admin.orders.store');
        Route::get('hotels/{hotel}/rooms', [AdminController::class, 'rooms'])->name('api.v1.admin.rooms');
        Route::post('hotels/{hotel}/room-types', [AdminController::class, 'storeRoomType'])->name('api.v1.admin.room-types.store');
        Route::post('hotels/{hotel}/rooms', [AdminController::class, 'storeRoom'])->name('api.v1.admin.rooms.store');
        Route::get('hotels/{hotel}/rates', [AdminController::class, 'rates'])->name('api.v1.admin.rates');
        Route::post('hotels/{hotel}/rates', [AdminController::class, 'storeRate'])->name('api.v1.admin.rates.store');
        Route::get('hotels/{hotel}/menu', [AdminController::class, 'menu'])->name('api.v1.admin.menu');
        Route::get('hotels/{hotel}/summary', [AdminController::class, 'summary'])->name('api.v1.admin.summary');
    });
});
