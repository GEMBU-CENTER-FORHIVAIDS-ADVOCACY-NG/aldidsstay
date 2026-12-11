<?php

namespace App\Http\Controllers\Teams;

use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teams\UpdateTeamMemberRequest;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class TeamMemberController extends Controller
{
    /**
     * Update the specified team member's role.
     */
    public function update(UpdateTeamMemberRequest $request, Team $team, User $user): RedirectResponse
    {
        Gate::authorize('updateMember', $team);

        $newRole = TeamRole::from($request->validated('role'));

        $team->memberships()
            ->where('user_id', $user->id)
            ->firstOrFail()
            ->update(['role' => $newRole]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member role updated.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }

    /**
     * Transfer hotel ownership to another member. The previous owner
     * becomes a manager, so no action is ever left ownerless.
     */
    public function transferOwnership(Request $request, Team $team, User $user): RedirectResponse
    {
        Gate::authorize('transferOwnership', $team);

        abort_if($user->is($request->user()), 422, __('You already own this hotel.'));
        abort_if($team->owner()?->is($user), 422, __('That member already owns this hotel.'));

        $target = $team->memberships()->where('user_id', $user->id)->firstOrFail();

        DB::transaction(function () use ($request, $team, $user, $target): void {
            $team->memberships()
                ->where('user_id', $request->user()->id)
                ->update(['role' => TeamRole::Manager->value]);

            $target->update(['role' => TeamRole::Owner]);

            AuditLog::create([
                'team_id' => $team->id,
                'user_id' => $request->user()->id,
                'action' => 'team.ownership_transferred',
                'description' => 'Transferred ownership of '.$team->name.' to '.$user->name.'.',
                'meta' => ['new_owner_id' => $user->id],
                'ip' => $request->ip(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ownership transferred to '.$user->name.'. You are now a manager.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }

    /**
     * Remove the specified team member.
     */
    public function destroy(Team $team, User $user): RedirectResponse
    {
        Gate::authorize('removeMember', $team);

        abort_if($team->owner()?->is($user), 403, __('The team owner cannot be removed.'));

        $team->memberships()
            ->where('user_id', $user->id)
            ->delete();

        if ($user->isCurrentTeam($team)) {
            $user->switchTeam($user->personalTeam());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member removed.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }
}
