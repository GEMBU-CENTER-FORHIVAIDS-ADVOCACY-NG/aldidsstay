<?php

use App\Http\Controllers\Booking\BookingController;
use Illuminate\Support\Facades\Route;

$prefix = config('hotel.public_path_prefix', 'h').'/{hotel}';

Route::prefix($prefix)->group(function (): void {
    Route::get('book', [BookingController::class, 'create'])->name('public.booking.create');
    Route::post('book', [BookingController::class, 'store'])->name('public.booking.store');
    Route::get('book/{booking:reference}', [BookingController::class, 'confirmation'])
        ->name('public.booking.confirmation');
    // Reachable by signed link from the confirmation email (guests may not have
    // an account), or by the booking owner / hotel staff.
    Route::get('my-bookings/{booking:reference}/print', [BookingController::class, 'print'])
        ->name('public.bookings.print');

    Route::middleware('auth')->group(function (): void {
        Route::get('my-bookings', [BookingController::class, 'index'])->name('public.bookings.index');
        Route::get('my-bookings/{booking:reference}', [BookingController::class, 'show'])->name('public.bookings.show');
        Route::post('my-bookings/{booking:reference}/cancel', [BookingController::class, 'cancel'])
            ->middleware('throttle:10,1')
            ->name('public.bookings.cancel');
    });
});
