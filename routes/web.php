<?php

use App\Http\Controllers\Admin\MenuCategoryController;
use App\Http\Controllers\Admin\MenuItemController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\RoomTypeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

require __DIR__.'/public.php';
require __DIR__.'/booking.php';

// Provider callbacks carry their own signatures, not a Laravel session.
Route::post('webhooks/{hotel}/paystack', [PaymentWebhookController::class, 'paystack'])
    ->middleware('throttle:60,1')
    ->name('webhooks.paystack');
Route::post('webhooks/{hotel}/flutterwave', [PaymentWebhookController::class, 'flutterwave'])
    ->middleware('throttle:60,1')
    ->name('webhooks.flutterwave');

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::resource('room-types', RoomTypeController::class)
            ->except('show')
            ->names('admin.room-types')
            ->parameters(['room-types' => 'roomType']);
        Route::resource('rooms', RoomController::class)
            ->except('show')
            ->names('admin.rooms');
        Route::resource('menu-categories', MenuCategoryController::class)
            ->except('show')
            ->names('admin.menu-categories')
            ->parameters(['menu-categories' => 'category']);
        Route::resource('menu-items', MenuItemController::class)
            ->except('show')
            ->names('admin.menu-items')
            ->parameters(['menu-items' => 'item']);

        Route::get('payments', [AdminPaymentController::class, 'index'])
            ->name('admin.payments.index');
        Route::post('payments/{payment:reference}/refund', [AdminPaymentController::class, 'refund'])
            ->middleware('throttle:10,1')
            ->name('admin.payments.refund');
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';
