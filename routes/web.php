<?php

use App\Enums\HotelStatus;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\GalleryImageController;
use App\Http\Controllers\Admin\GuestController;
use App\Http\Controllers\Admin\HousekeepingController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\LoyaltyController;
use App\Http\Controllers\Admin\MenuCategoryController;
use App\Http\Controllers\Admin\MenuItemController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PosController;
use App\Http\Controllers\Admin\ReactPollController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReservationController;
use App\Http\Controllers\Admin\RestaurantTableController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\RoomRateOverrideController;
use App\Http\Controllers\Admin\RoomTypeController;
use App\Http\Controllers\Admin\WalletController as AdminWalletController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FrontDeskController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\SetLocale;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

Route::get('/', function () {
    $hotels = Team::query()
        ->where('is_public', true)
        ->where('status', HotelStatus::Active->value)
        ->where('is_personal', false)
        ->orderBy('name')
        ->get(['id', 'name', 'slug', 'city', 'state', 'logo_path', 'cover_path', 'description', 'star_rating']);

    if ($hotels->count() === 1) {
        return redirect()->route('public.home', $hotels->first()->slug);
    }

    if ($hotels->isEmpty()) {
        return Inertia::render('welcome');
    }

    return Inertia::render('public/hotels', [
        'hotels' => $hotels->map(fn (Team $hotel) => [
            'id' => $hotel->id,
            'name' => $hotel->name,
            'slug' => $hotel->slug,
            'city' => $hotel->city,
            'state' => $hotel->state,
            'description' => $hotel->description,
            'starRating' => $hotel->star_rating,
            'logoUrl' => $hotel->logoUrl(),
            'coverUrl' => $hotel->coverUrl(),
            'url' => route('public.home', $hotel->slug),
        ])->values(),
    ]);
})->name('home');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

Route::post('locale', function (Request $request) {
    $locale = $request->validate([
        'locale' => ['required', Rule::in(SetLocale::SUPPORTED)],
    ])['locale'];

    $request->session()->put('locale', $locale);

    return back()->withCookie(cookie('locale', $locale, 60 * 24 * 365));
})->middleware('throttle:20,1')->name('locale.update');

require __DIR__.'/public.php';
require __DIR__.'/booking.php';

// Provider callbacks carry their own signatures, not a Laravel session.
Route::post('webhooks/{hotel}/paystack', [PaymentWebhookController::class, 'paystack'])
    ->middleware('throttle:60,1')
    ->name('webhooks.paystack');
Route::post('webhooks/{hotel}/flutterwave', [PaymentWebhookController::class, 'flutterwave'])
    ->middleware('throttle:60,1')
    ->name('webhooks.flutterwave');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('portfolio', PortfolioController::class)->name('portfolio');
});

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::post('react-poll', ReactPollController::class)
            ->middleware('throttle:30,1')
            ->name('admin.react-poll');
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('restaurant-dashboard', [DashboardController::class, 'restaurant'])
            ->name('restaurant-dashboard');
        Route::get('front-desk', [FrontDeskController::class, 'index'])->name('front-desk.index');
        Route::post('front-desk/handover', [FrontDeskController::class, 'storeHandover'])->name('front-desk.handover');
        Route::resource('room-types', RoomTypeController::class)
            ->except('show')
            ->names('admin.room-types')
            ->parameters(['room-types' => 'roomType']);
        Route::resource('rooms', RoomController::class)
            ->except('show')
            ->names('admin.rooms');
        Route::post('rooms/{room}/status', [RoomController::class, 'updateStatus'])
            ->name('admin.rooms.status');
        Route::resource('rates', RoomRateOverrideController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->names('admin.rates')
            ->parameters(['rates' => 'rate']);
        Route::post('menu-categories/reorder', [MenuCategoryController::class, 'reorder'])->name('admin.menu-categories.reorder');
        Route::resource('menu-categories', MenuCategoryController::class)
            ->except('show')
            ->names('admin.menu-categories')
            ->parameters(['menu-categories' => 'category']);
        Route::resource('menu-items', MenuItemController::class)
            ->except('show')
            ->names('admin.menu-items')
            ->parameters(['menu-items' => 'item']);

        Route::get('inventory', [InventoryController::class, 'index'])->name('admin.inventory.index');
        Route::post('inventory', [InventoryController::class, 'store'])->name('admin.inventory.store');
        Route::put('inventory/{inventoryItem}', [InventoryController::class, 'update'])->name('admin.inventory.update');
        Route::post('inventory/{inventoryItem}/adjust', [InventoryController::class, 'adjust'])->name('admin.inventory.adjust');
        Route::get('inventory/{inventoryItem}/movements', [InventoryController::class, 'movements'])->name('admin.inventory.movements');
        Route::delete('inventory/{inventoryItem}', [InventoryController::class, 'destroy'])->name('admin.inventory.destroy');

        Route::get('bookings', [AdminBookingController::class, 'index'])
            ->name('admin.bookings.index');
        Route::get('bookings/calendar', [AdminBookingController::class, 'calendar'])
            ->name('admin.bookings.calendar');
        Route::get('bookings/create', [AdminBookingController::class, 'create'])
            ->name('admin.bookings.create');
        Route::post('bookings', [AdminBookingController::class, 'store'])
            ->name('admin.bookings.store');
        Route::get('bookings/{booking}/folio', [AdminBookingController::class, 'folio'])
            ->name('admin.bookings.folio');
        Route::get('bookings/{booking}', [AdminBookingController::class, 'show'])
            ->name('admin.bookings.show');
        Route::post('bookings/{booking}/payments', [AdminBookingController::class, 'takePayment'])
            ->middleware('throttle:20,1')
            ->name('admin.bookings.payments.store');
        Route::post('bookings/{booking}/check-in', [AdminBookingController::class, 'checkIn'])
            ->name('admin.bookings.check-in');
        Route::post('bookings/{booking}/check-out', [AdminBookingController::class, 'checkOut'])
            ->name('admin.bookings.check-out');
        Route::post('bookings/{booking}/cancel', [AdminBookingController::class, 'cancel'])
            ->name('admin.bookings.cancel');
        Route::put('bookings/{booking}', [AdminBookingController::class, 'update'])
            ->name('admin.bookings.update');
        Route::post('bookings/{booking}/no-show', [AdminBookingController::class, 'noShow'])
            ->name('admin.bookings.no-show');
        Route::post('bookings/{booking}/charges', [AdminBookingController::class, 'addCharge'])
            ->name('admin.bookings.charges.store');
        Route::post('bookings/{booking}/payment-link', [AdminBookingController::class, 'sendPaymentLink'])
            ->middleware('throttle:10,1')
            ->name('admin.bookings.payment-link');

        Route::get('payments', [AdminPaymentController::class, 'index'])
            ->name('admin.payments.index');
        Route::get('payments/export', [AdminPaymentController::class, 'export'])
            ->name('admin.payments.export');
        Route::get('payments/{payment:reference}/receipt', [AdminPaymentController::class, 'receipt'])
            ->name('admin.payments.receipt');
        Route::post('payments/{payment:reference}/refund', [AdminPaymentController::class, 'refund'])
            ->middleware('throttle:10,1')
            ->name('admin.payments.refund');

        Route::get('wallets', [AdminWalletController::class, 'index'])
            ->name('admin.wallets.index');
        Route::get('wallets/export', [AdminWalletController::class, 'export'])
            ->name('admin.wallets.export');
        Route::get('wallets/{wallet}', [AdminWalletController::class, 'show'])
            ->name('admin.wallets.show');
        Route::post('wallets/{wallet}/topup', [AdminWalletController::class, 'frontDeskTopup'])
            ->middleware('throttle:20,1')
            ->name('admin.wallets.topup');
        Route::post('wallets/{wallet}/adjust', [AdminWalletController::class, 'adjust'])
            ->middleware('throttle:20,1')
            ->name('admin.wallets.adjust');
        Route::post('wallets/{wallet}/adjustments/{adjustment}/approve', [AdminWalletController::class, 'approveAdjustment'])->name('admin.wallets.adjustments.approve');
        Route::post('wallets/{wallet}/adjustments/{adjustment}/reject', [AdminWalletController::class, 'rejectAdjustment'])->name('admin.wallets.adjustments.reject');
        Route::post('wallets/{wallet}/withdrawals/{withdrawal}/approve', [AdminWalletController::class, 'approveWithdrawal'])->name('admin.wallets.withdrawals.approve');
        Route::post('wallets/{wallet}/withdrawals/{withdrawal}/reject', [AdminWalletController::class, 'rejectWithdrawal'])->name('admin.wallets.withdrawals.reject');
        Route::post('wallets/{wallet}/withdrawals/{withdrawal}/pay', [AdminWalletController::class, 'markWithdrawalPaid'])->name('admin.wallets.withdrawals.pay');
        Route::get('wallets/{wallet}/topups/{topup}/receipt', [AdminWalletController::class, 'topupReceipt'])->name('admin.wallets.topups.receipt');
        Route::post('wallets/{wallet}/freeze', [AdminWalletController::class, 'freeze'])
            ->name('admin.wallets.freeze');
        Route::post('wallets/{wallet}/unfreeze', [AdminWalletController::class, 'unfreeze'])
            ->name('admin.wallets.unfreeze');

        Route::get('guests', [GuestController::class, 'index'])->name('admin.guests.index');
        Route::get('guests/create', [GuestController::class, 'create'])->name('admin.guests.create');
        Route::post('guests', [GuestController::class, 'store'])->name('admin.guests.store');
        Route::get('guests/{guest}', [GuestController::class, 'show'])->name('admin.guests.show');
        Route::get('guests/{guest}/edit', [GuestController::class, 'edit'])->name('admin.guests.edit');
        Route::put('guests/{guest}', [GuestController::class, 'update'])->name('admin.guests.update');
        Route::post('guests/{guest}/activation', [GuestController::class, 'deactivate'])
            ->name('admin.guests.activation');
        Route::post('guests/{guest}/invite-account', [GuestController::class, 'inviteAccount'])->name('admin.guests.invite-account');
        Route::delete('guests/{guest}', [GuestController::class, 'destroy'])->name('admin.guests.destroy');

        Route::get('customers', [CustomerController::class, 'index'])->name('admin.customers.index');
        Route::get('customers/create', [CustomerController::class, 'create'])->name('admin.customers.create');
        Route::post('customers', [CustomerController::class, 'store'])->name('admin.customers.store');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('admin.customers.show');
        Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('admin.customers.edit');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('admin.customers.update');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('admin.customers.destroy');

        Route::get('reservations', [ReservationController::class, 'index'])->name('admin.reservations.index');
        Route::post('reservations', [ReservationController::class, 'store'])->name('admin.reservations.store');
        Route::post('reservations/blocked-dates', [ReservationController::class, 'blockDate'])
            ->name('admin.reservations.blocked-dates.store');
        Route::post('reservations/blocked-dates/remove', [ReservationController::class, 'unblockDate'])
            ->name('admin.reservations.blocked-dates.destroy');
        Route::post('reservations/{reservation}/status', [ReservationController::class, 'updateStatus'])
            ->name('admin.reservations.status');
        Route::delete('reservations/{reservation}', [ReservationController::class, 'destroy'])
            ->name('admin.reservations.destroy');

        Route::get('orders', [OrderController::class, 'index'])->name('admin.orders.index');
        Route::post('orders', [OrderController::class, 'store'])->name('admin.orders.store');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('admin.orders.show');
        Route::get('orders/{order}/receipt', [OrderController::class, 'receipt'])->name('admin.orders.receipt');
        Route::post('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('admin.orders.status');
        Route::post('orders/{order}/payments', [OrderController::class, 'takePayment'])->name('admin.orders.payments.store');

        Route::get('pos', [PosController::class, 'index'])->name('admin.pos.index');
        Route::get('pos/kitchen', [PosController::class, 'kitchen'])->name('admin.pos.kitchen');
        Route::post('pos/orders/{order}/status', [PosController::class, 'orderStatus'])->name('admin.pos.orders.status');
        Route::post('pos/orders/{order}/transfer-table', [PosController::class, 'transferTable'])->name('admin.pos.orders.transfer-table');
        Route::post('pos/orders/{order}/items', [PosController::class, 'addItems'])->name('admin.pos.orders.items');
        Route::post('pos/orders/{order}/merge', [PosController::class, 'mergeOrders'])->name('admin.pos.orders.merge');
        Route::post('pos/orders/{order}/split', [PosController::class, 'splitOrder'])->name('admin.pos.orders.split');
        Route::post('pos/orders/{order}/items/{item}/void', [PosController::class, 'voidItem'])->name('admin.pos.orders.items.void');
        Route::post('pos/orders/{order}/payments', [PosController::class, 'takePayment'])->name('admin.pos.orders.payments');
        Route::post('pos/orders/{order}/payment-link', [PosController::class, 'paymentLink'])->middleware('throttle:10,1')->name('admin.pos.orders.payment-link');
        Route::get('pos/orders/{order}/ticket', [PosController::class, 'kitchenTicket'])->name('admin.pos.orders.ticket');
        Route::post('pos/shifts', [PosController::class, 'openShift'])->name('admin.pos.shifts.store');
        Route::post('pos/shifts/{shift}/close', [PosController::class, 'closeShift'])->name('admin.pos.shifts.close');
        Route::post('pos/shifts/{shift}/cash-movements', [PosController::class, 'cashMovement'])
            ->name('admin.pos.shifts.cash-movements');
        Route::get('pos/shifts/{shift}/report', [PosController::class, 'shiftReport'])->name('admin.pos.shifts.report');

        Route::get('reviews', [ReviewController::class, 'index'])->name('admin.reviews.index');
        Route::put('reviews/{review}', [ReviewController::class, 'update'])->name('admin.reviews.update');
        Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->name('admin.reviews.destroy');

        Route::resource('offers', OfferController::class)
            ->except(['show'])
            ->names('admin.offers');

        Route::get('contact-messages', [ContactMessageController::class, 'index'])->name('admin.contact-messages.index');
        Route::put('contact-messages/{message}', [ContactMessageController::class, 'update'])->name('admin.contact-messages.update');
        Route::delete('contact-messages/{message}', [ContactMessageController::class, 'destroy'])->name('admin.contact-messages.destroy');

        Route::get('reports/rooms-guests', [ReportController::class, 'roomsGuests'])->name('admin.reports.rooms-guests');
        Route::get('reports/inventory', [ReportController::class, 'inventory'])->name('admin.reports.inventory');
        Route::get('reports/customers', [ReportController::class, 'customers'])->name('admin.reports.customers');
        Route::get('reports/items', [ReportController::class, 'items'])->name('admin.reports.items');
        Route::get('reports', [ReportController::class, 'index'])->name('admin.reports.index');
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('admin.audit-logs.index');
        Route::resource('gallery', GalleryImageController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->names('admin.gallery')
            ->parameters(['gallery' => 'galleryImage']);

        Route::get('loyalty', [LoyaltyController::class, 'index'])->name('admin.loyalty.index');
        Route::post('loyalty/{account}/adjust', [LoyaltyController::class, 'adjust'])->name('admin.loyalty.adjust');

        Route::get('housekeeping', [HousekeepingController::class, 'index'])->name('admin.housekeeping.index');
        Route::post('housekeeping', [HousekeepingController::class, 'store'])->name('admin.housekeeping.store');
        Route::post('housekeeping/{task}/status', [HousekeepingController::class, 'updateStatus'])->name('admin.housekeeping.status');
        Route::delete('housekeeping/{task}', [HousekeepingController::class, 'destroy'])->name('admin.housekeeping.destroy');

        Route::get('restaurant-tables', [RestaurantTableController::class, 'index'])->name('admin.restaurant-tables.index');
        Route::post('restaurant-tables', [RestaurantTableController::class, 'store'])->name('admin.restaurant-tables.store');
        Route::put('restaurant-tables/{restaurantTable}', [RestaurantTableController::class, 'update'])->name('admin.restaurant-tables.update');
        Route::delete('restaurant-tables/{restaurantTable}', [RestaurantTableController::class, 'destroy'])->name('admin.restaurant-tables.destroy');

    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';
