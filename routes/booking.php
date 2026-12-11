<?php

use App\Http\Controllers\Booking\BookingController;
use App\Http\Controllers\Payments\PaymentController;
use App\Http\Controllers\Wallet\WalletController;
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

    // The initialize action is reached from a signed link on the confirmation
    // page, so guests without accounts can pay too.
    Route::post('bookings/{booking}/pay', [PaymentController::class, 'initializeBooking'])
        ->middleware('throttle:10,1')
        ->name('public.payments.booking.initialize');
    Route::get('payments/{payment:reference}/callback', [PaymentController::class, 'callback'])
        ->middleware('throttle:20,1')
        ->name('public.payments.callback');

    Route::middleware('auth')->group(function (): void {
        Route::get('dashboard', [BookingController::class, 'guestDashboard'])->name('public.dashboard');
        Route::get('wallet', [WalletController::class, 'index'])->name('public.wallet.index');
        Route::get('wallet/topup', [WalletController::class, 'topup'])->name('public.wallet.topup');
        Route::post('wallet/topups', [WalletController::class, 'storeTopup'])
            ->middleware('throttle:20,1')
            ->name('public.wallet.topups.store');
        Route::get('wallet/statement', [WalletController::class, 'statement'])->name('public.wallet.statement');
        Route::get('wallet/transactions/{transaction}', [WalletController::class, 'transactionDetail'])->name('public.wallet.transactions.show');
        Route::post('wallet/topups/{topup}/retry', [WalletController::class, 'retryTopup'])->middleware('throttle:20,1')->name('public.wallet.topups.retry');
        Route::post('wallet/loyalty/redeem', [WalletController::class, 'redeemLoyalty'])->middleware('throttle:20,1')->name('public.wallet.loyalty.redeem');
        Route::post('wallet/transfer', [WalletController::class, 'transfer'])->middleware('throttle:20,1')->name('public.wallet.transfer');
        Route::post('wallet/withdrawals', [WalletController::class, 'requestWithdrawal'])->middleware('throttle:10,1')->name('public.wallet.withdrawals.store');
        Route::post('bookings/{booking}/pay-wallet', [WalletController::class, 'payBookingWithWallet'])
            ->middleware('throttle:20,1')
            ->name('public.payments.booking.wallet');

        Route::get('my-bookings', [BookingController::class, 'index'])->name('public.bookings.index');
        Route::get('my-bookings/{booking:reference}', [BookingController::class, 'show'])->name('public.bookings.show');
        Route::post('my-bookings/{booking:reference}/cancel', [BookingController::class, 'cancel'])
            ->middleware('throttle:10,1')
            ->name('public.bookings.cancel');
        Route::post('my-bookings/{booking:reference}/modify', [BookingController::class, 'modify'])
            ->middleware('throttle:10,1')
            ->name('public.bookings.modify');
    });
});
