<?php

namespace App\Http\Controllers\Settings;

use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateWalletSettingsRequest;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Services\Wallets\WalletSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WalletSettingsController extends Controller
{
    public function __construct(private readonly WalletSettings $wallets) {}

    public function edit(Request $request, Team $team): Response
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        return Inertia::render('settings/wallet', [
            'team' => [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
            ],
            'rules' => $this->wallets->presentation($team),
            'currency' => $team->currency ?: config('hotel.currency', 'NGN'),
            'canManage' => true,
            'csrfToken' => csrf_token(),
        ]);
    }

    public function update(UpdateWalletSettingsRequest $request, Team $team): RedirectResponse
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $team): void {
            $values = [
                'wallet.enabled' => (bool) ($validated['enabled'] ?? false),
                'wallet.min_topup' => (float) $validated['min_topup'],
                'wallet.max_topup' => (float) $validated['max_topup'],
                'wallet.max_balance' => (float) $validated['max_balance'],
                'wallet.daily_spend_limit' => (float) $validated['daily_spend_limit'],
                'wallet.per_transaction_limit' => (float) $validated['per_transaction_limit'],
                'wallet.requires_pin' => (bool) ($validated['requires_pin'] ?? false),
                'wallet.refund_to_wallet_default' => (bool) ($validated['refund_to_wallet_default'] ?? false),
                'wallet.bonus_rules' => $this->wallets->normalizeBonusRules($validated['bonus_rules'] ?? []),
            ];

            foreach ($values as $key => $value) {
                Setting::put($key, $value);
            }

            AuditLog::create([
                'team_id' => $team->id,
                'user_id' => auth()->id(),
                'action' => 'wallet.settings.updated',
                'description' => 'Updated wallet settings.',
                'meta' => ['enabled' => $values['wallet.enabled']],
                'ip' => request()->ip(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wallet settings saved.')]);

        return back();
    }

    private function authorize(?User $user, Team $team): void
    {
        abort_if($user === null, 403);
        abort_unless(
            $user->isSuperAdmin() || $user->hasTeamPermission($team, TeamPermission::ManageWallet),
            403,
        );
    }
}
