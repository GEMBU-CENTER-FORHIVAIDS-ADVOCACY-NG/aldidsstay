<?php

namespace App\Http\Controllers\Settings;

use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Services\Loyalty\LoyaltySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LoyaltySettingsController extends Controller
{
    public function __construct(private readonly LoyaltySettings $loyalty) {}

    public function edit(Request $request, Team $team): Response
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        return Inertia::render('settings/loyalty', [
            'team' => ['id' => $team->id, 'name' => $team->name, 'slug' => $team->slug],
            'rules' => $this->loyalty->presentation($team),
            'currency' => $team->currency ?: config('hotel.currency', 'NGN'),
            'canManage' => true,
        ]);
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        $validated = $request->validate([
            'enabled' => ['boolean'],
            'earn_points_per_100' => ['required', 'integer', 'min:0', 'max:1000'],
            'redeem_value' => ['required', 'numeric', 'min:0'],
            'min_redeem_points' => ['required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($validated, $team): void {
            Setting::put('loyalty.enabled', (bool) ($validated['enabled'] ?? false));
            Setting::put('loyalty.earn_points_per_100', (int) $validated['earn_points_per_100']);
            Setting::put('loyalty.redeem_value', (float) $validated['redeem_value']);
            Setting::put('loyalty.min_redeem_points', (int) $validated['min_redeem_points']);

            AuditLog::create([
                'team_id' => $team->id,
                'user_id' => auth()->id(),
                'action' => 'loyalty.settings.updated',
                'description' => 'Updated loyalty settings.',
                'ip' => request()->ip(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Loyalty settings saved.')]);

        return back();
    }

    private function authorize(?User $user, Team $team): void
    {
        abort_if($user === null, 403);
        abort_unless(
            $user->isSuperAdmin() || $user->hasTeamPermission($team, TeamPermission::ManageSettings),
            403,
        );
    }
}
