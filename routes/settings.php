<?php

use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Settings\ApiSettingsController;
use App\Http\Controllers\Settings\LoyaltySettingsController;
use App\Http\Controllers\Settings\RoleSettingsController;
use App\Http\Controllers\Settings\PaymentSettingsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\WalletSettingsController;
use App\Http\Controllers\Teams\TeamController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\Teams\TeamMemberController;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    Route::middleware(EnsureTeamMembership::class)->group(function () {
        Route::get('settings/payments/{team?}', [PaymentSettingsController::class, 'edit'])
            ->name('settings.payments.edit');
        Route::put('settings/payments/{team?}', [PaymentSettingsController::class, 'update'])
            ->name('settings.payments.update');
        Route::post('settings/payments/{team?}/test/{provider}', [PaymentSettingsController::class, 'test'])
            ->middleware('throttle:10,1')
            ->name('settings.payments.test');

        Route::get('settings/roles/{team?}', [RoleSettingsController::class, 'edit'])
            ->name('settings.roles.edit');
        Route::put('settings/roles/{team?}', [RoleSettingsController::class, 'update'])
            ->name('settings.roles.update');
        Route::post('settings/roles/{team?}/reset', [RoleSettingsController::class, 'reset'])
            ->name('settings.roles.reset');

        Route::get('settings/api/{team?}', [ApiSettingsController::class, 'edit'])
            ->name('settings.api.edit');
        Route::post('settings/api/{team?}/generate', [ApiSettingsController::class, 'generate'])
            ->name('settings.api.generate');
        Route::post('settings/api/{team?}/revoke', [ApiSettingsController::class, 'revoke'])
            ->name('settings.api.revoke');

        Route::get('settings/loyalty/{team?}', [LoyaltySettingsController::class, 'edit'])
            ->name('settings.loyalty.edit');
        Route::put('settings/loyalty/{team?}', [LoyaltySettingsController::class, 'update'])
            ->name('settings.loyalty.update');

        Route::get('settings/wallet/{team?}', [WalletSettingsController::class, 'edit'])
            ->name('settings.wallet.edit');
        Route::put('settings/wallet/{team?}', [WalletSettingsController::class, 'update'])
            ->name('settings.wallet.update');
    });

    Route::get('settings/teams', [TeamController::class, 'index'])->name('teams.index');
    Route::post('settings/teams', [TeamController::class, 'store'])->name('teams.store');

    Route::middleware(EnsureTeamMembership::class)->group(function () {
        Route::get('settings/teams/{team}', [TeamController::class, 'edit'])->name('teams.edit');
        Route::patch('settings/teams/{team}', [TeamController::class, 'update'])->name('teams.update');
        Route::delete('settings/teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');
        Route::post('settings/teams/{team}/switch', [TeamController::class, 'switch'])->name('teams.switch');
        Route::delete('settings/teams/{team}/leave', [TeamController::class, 'leave'])->name('teams.leave');

        Route::post('settings/teams/{team}/members/{user}/transfer-ownership', [TeamMemberController::class, 'transferOwnership'])->name('teams.members.transfer-ownership');
        Route::patch('settings/teams/{team}/members/{user}', [TeamMemberController::class, 'update'])->name('teams.members.update');
        Route::delete('settings/teams/{team}/members/{user}', [TeamMemberController::class, 'destroy'])->name('teams.members.destroy');

        Route::post('settings/teams/{team}/invitations', [TeamInvitationController::class, 'store'])->name('teams.invitations.store');
        Route::delete('settings/teams/{team}/invitations/{invitation}', [TeamInvitationController::class, 'destroy'])->name('teams.invitations.destroy');
    });

    Route::middleware(EnsureTeamMembership::class)
        ->prefix('settings/staff/{current_team}')
        ->name('settings.staff.')
        ->group(function () {
            Route::get('/', [StaffController::class, 'index'])->name('index');
            Route::put('{member}/role', [StaffController::class, 'updateRole'])->name('role');
            Route::delete('{member}', [StaffController::class, 'destroy'])->name('destroy');
            Route::post('invitations', [StaffController::class, 'invite'])->name('invite');
            Route::delete('invitations/{invitation}', [StaffController::class, 'cancelInvitation'])
                ->name('invitations.destroy');
        });
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
