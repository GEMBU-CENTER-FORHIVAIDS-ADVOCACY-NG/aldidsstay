<?php

namespace App\Http\Controllers\Settings;

use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureHotelApiKey;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ApiSettingsController extends Controller
{
    public function edit(Request $request, Team $team): Response
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        $hasKey = Setting::withoutHotelScope()
            ->where('team_id', $team->id)
            ->where('key', EnsureHotelApiKey::SETTING_KEY)
            ->exists();
        $hint = Setting::withoutHotelScope()
            ->where('team_id', $team->id)
            ->where('key', 'api.key_hint')
            ->value('value');

        return Inertia::render('settings/api', [
            'team' => ['id' => $team->id, 'name' => $team->name, 'slug' => $team->slug],
            'hasKey' => $hasKey,
            'keyHint' => is_string($hint) ? $hint : null,
            'generatedKey' => $request->session()->get('generatedApiKey'),
            'baseUrl' => url('/api/v1'),
        ]);
    }

    public function generate(Request $request, Team $team): RedirectResponse
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        $plain = 'ask_'.Str::random(40);

        DB::transaction(function () use ($team, $plain, $request): void {
            Setting::withoutHotelScope()->updateOrCreate(
                ['team_id' => $team->id, 'key' => EnsureHotelApiKey::SETTING_KEY],
                ['value' => hash('sha256', $plain)],
            );
            Setting::withoutHotelScope()->updateOrCreate(
                ['team_id' => $team->id, 'key' => 'api.key_hint'],
                ['value' => '••••'.substr($plain, -4)],
            );

            AuditLog::create([
                'team_id' => $team->id,
                'user_id' => $request->user()?->id,
                'action' => 'api.key_generated',
                'description' => 'Generated a new API key for '.$team->name.'.',
                'ip' => $request->ip(),
            ]);
        });

        return back()->with('generatedApiKey', $plain);
    }

    public function revoke(Request $request, Team $team): RedirectResponse
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        Setting::withoutHotelScope()
            ->where('team_id', $team->id)
            ->whereIn('key', [EnsureHotelApiKey::SETTING_KEY, 'api.key_hint'])
            ->delete();

        AuditLog::create([
            'team_id' => $team->id,
            'user_id' => $request->user()?->id,
            'action' => 'api.key_revoked',
            'description' => 'Revoked the API key for '.$team->name.'.',
            'ip' => $request->ip(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('API key revoked.')]);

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
