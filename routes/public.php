<?php

use App\Http\Controllers\Site\HotelController;
use App\Http\Controllers\Site\NewsletterController;
use Illuminate\Support\Facades\Route;

/*
 * Public, guest-facing hotel pages. The {hotel} slug is resolved by
 * ResolveHotelContext, so every query in the controller is hotel-scoped.
 */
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

    Route::inertia('terms', 'public/terms')->name('public.terms');
    Route::inertia('privacy', 'public/privacy')->name('public.privacy');
    Route::inertia('faq', 'public/faq')->name('public.faq');
});
