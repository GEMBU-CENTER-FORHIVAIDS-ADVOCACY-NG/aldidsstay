<?php

namespace App\Http\Responses\Concerns;

use App\Enums\TeamPermission;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

trait RedirectsToCurrentTeam
{
    protected function redirectPathForCurrentTeam(Request $request, string $redirect): string
    {
        $user = $request->user();
        $team = $this->currentTeam($request);

        if ($team === null || $team->is_personal) {
            $hotelTeam = $user?->teams()->where('teams.is_personal', false)->first()
                ?? $user?->ownedTeams()->where('teams.is_personal', false)->first();

            if ($hotelTeam) {
                $user?->switchTeam($hotelTeam);

                return $this->roleHomePath($user, $hotelTeam, $redirect);
            }

            return '/';
        }

        return $this->roleHomePath($user, $team, $redirect);
    }

    /**
     * Land each role on the screen it owns: dashboard for report viewers,
     * POS for order-takers, kitchen board for kitchen staff.
     */
    protected function roleHomePath($user, Team $team, string $redirect): string
    {
        URL::defaults(['current_team' => $team->slug]);

        if ($user === null || $user->isSuperAdmin() || $user->hasHotelPermission(TeamPermission::ViewReports, $team)) {
            return "/{$team->slug}{$redirect}";
        }

        if ($user->hasHotelPermission(TeamPermission::TakeOrders, $team)) {
            return "/{$team->slug}/pos";
        }

        if ($user->hasHotelPermission(TeamPermission::PrepareOrders, $team)) {
            return "/{$team->slug}/pos/kitchen";
        }

        if ($user->hasHotelPermission(TeamPermission::ManageHousekeeping, $team)) {
            return "/{$team->slug}/housekeeping";
        }

        return '/';
    }

    protected function currentTeam(Request $request): ?Team
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        $team = $user->currentTeam;

        if ($team && ! $team->is_personal) {
            return $team;
        }

        return $user->teams()->where('teams.is_personal', false)->first()
            ?? $user->ownedTeams()->where('teams.is_personal', false)->first()
            ?? $team
            ?? $user->personalTeam()
            ?? $user->teams()->first();
    }
}
