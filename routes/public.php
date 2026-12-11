<?php

use App\Http\Controllers\Site\GuestOrderController;
use App\Http\Controllers\Site\GuestReservationController;
use App\Http\Controllers\Site\HotelController;
use App\Http\Controllers\Site\NewsletterController;
use Illuminate\Support\Facades\Route;

/*
 * Public, guest-facing hotel pages. The {hotel} slug is resolved by
 * ResolveHotelContext, so every query in the controller is hotel-scoped.
 */
Route::get(config('hotel.public_path_prefix', 'h'), [HotelController::class, 'index'])->name('public.hotels');

Route::prefix(config('hotel.public_path_prefix', 'h').'/{hotel}')->group(function () {
    Route::get('/', [HotelController::class, 'home'])->name('public.home');
    Route::get('about', [HotelController::class, 'about'])->name('public.about');
    Route::get('rooms', [HotelController::class, 'rooms'])->name('public.rooms');
    Route::get('rooms/{slug}', [HotelController::class, 'room'])->name('public.room');
    Route::get('restaurant', [HotelController::class, 'restaurant'])->name('public.restaurant');
    Route::get('menu', [HotelController::class, 'menu'])->name('public.menu');
    Route::get('gallery', [HotelController::class, 'gallery'])->name('public.gallery');
    Route::get('contact', [HotelController::class, 'contact'])->name('public.contact');
    Route::post('contact', [HotelController::class, 'contactStore'])
        ->middleware('throttle:10,1')
        ->name('public.contact.store');
    Route::get('review', [HotelController::class, 'review'])->name('public.review');
    Route::post('review', [HotelController::class, 'reviewStore'])
        ->middleware('throttle:10,1')
        ->name('public.review.store');
    Route::post('newsletter', [NewsletterController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('public.newsletter.store');

    Route::get('order', [GuestOrderController::class, 'checkout'])->name('public.orders.checkout');
    Route::post('orders', [GuestOrderController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('public.orders.store');
    Route::post('my-orders/{orderNumber}/pay', [GuestOrderController::class, 'initializePayment'])
        ->middleware('throttle:10,1')
        ->name('public.payments.order.initialize');
    Route::post('my-orders/{orderNumber}/pay-wallet', [GuestOrderController::class, 'payWithWallet'])
        ->middleware('throttle:20,1')
        ->name('public.payments.order.wallet');

    Route::get('reserve', [GuestReservationController::class, 'create'])->name('public.reservations.create');
    Route::post('reserve', [GuestReservationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('public.reservations.store');
    Route::get('my-reservations/{reservation}', [GuestReservationController::class, 'show'])
        ->name('public.reservations.show');
    Route::post('my-reservations/{reservation}/cancel', [GuestReservationController::class, 'cancel'])
        ->middleware('throttle:10,1')
        ->name('public.reservations.cancel');

    Route::middleware('auth')->group(function (): void {
        Route::get('my-orders', [GuestOrderController::class, 'index'])->name('public.orders.index');
        Route::get('my-reservations', [GuestReservationController::class, 'index'])->name('public.reservations.index');
    });
    Route::get('my-orders/{orderNumber}', [GuestOrderController::class, 'show'])->name('public.orders.show');

    Route::inertia('terms', 'public/terms')->name('public.terms');
    Route::inertia('privacy', 'public/privacy')->name('public.privacy');
    Route::inertia('faq', 'public/faq')->name('public.faq');
});
