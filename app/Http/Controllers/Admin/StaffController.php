<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TeamPermission;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\Teams\TeamInvitation as TeamInvitationNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function index(Request $request, string $currentTeam): Response
    {
        $hotel = currentHotel();
        abort_if($hotel === null, 404);

        Gate::authorize('view', $hotel);

        abort_unless(
            $request->user()?->isSuperAdmin() || collect([
                TeamPermission::AddMember,
                TeamPermission::UpdateMember,
                TeamPermission::RemoveMember,
                TeamPermission::CreateInvitation,
            ])->contains(fn (TeamPermission $permission) => $request->user()?->hasHotelPermission($permission, $hotel)),
            403,
            'You do not have permission to manage staff at this hotel.',
        );

        return Inertia::render('settings/staff/index', [
            'members' => $hotel->members()
                ->paginate(20, ['users.*'], 'members_page')
                ->withQueryString()
                ->through(fn (User $member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'role' => $member->getRelation('pivot')->role->value,
                    'roleLabel' => $member->getRelation('pivot')->role->label(),
                    'isSelf' => $member->id === request()->user()?->id,
                ]),
            'invitations' => $hotel->invitations()
                ->whereNull('accepted_at')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
                ->latest()
                ->paginate(20, ['*'], 'invitations_page')
                ->withQueryString()
                ->through(fn (TeamInvitation $invitation) => [
                    'code' => $invitation->code,
                    'email' => $invitation->email,
                    'role' => $invitation->role->value,
                    'roleLabel' => $invitation->role->label(),
                    'expiresAt' => $invitation->expires_at?->toDayDateTimeString(),
                ]),
            'roles' => TeamRole::assignable(),
            'staffPermissions' => [
                'update' => Gate::allows('updateMember', $hotel),
                'remove' => Gate::allows('removeMember', $hotel),
                'invite' => Gate::allows('inviteMember', $hotel),
                'cancelInvite' => Gate::allows('cancelInvitation', $hotel),
            ],
        ]);
    }

    public function updateRole(Request $request, string $currentTeam, string $member): RedirectResponse
    {
        $hotel = currentHotel();
        abort_if($hotel === null, 404);

        Gate::authorize('updateMember', $hotel);

        $data = $request->validate([
            'role' => ['required', Rule::enum(TeamRole::class), Rule::notIn([TeamRole::Owner->value])],
        ]);

        /** @var Membership $membership */
        $membership = $hotel->memberships()
            ->where('user_id', $member)
            ->firstOrFail();

        abort_if($membership->role === TeamRole::Owner, 422, 'The hotel owner role cannot be changed.');
        abort_if($membership->user_id === $request->user()?->id, 422, 'You cannot change your own role.');

        $membership->update(['role' => TeamRole::from($data['role'])]);

        $this->audit($request, $hotel, 'staff.role_updated', 'Changed staff role to '.$data['role'].'.', (int) $member);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Staff role updated.')]);

        return back();
    }

    public function destroy(Request $request, string $currentTeam, string $member): RedirectResponse
    {
        $hotel = currentHotel();
        abort_if($hotel === null, 404);

        Gate::authorize('removeMember', $hotel);

        /** @var Membership $membership */
        $membership = $hotel->memberships()
            ->where('user_id', $member)
            ->firstOrFail();

        abort_if($membership->role === TeamRole::Owner, 422, 'The hotel owner cannot be removed.');
        abort_if($membership->user_id === $request->user()?->id, 422, 'You cannot remove yourself.');

        $membership->delete();

        $this->audit($request, $hotel, 'staff.removed', 'Removed a staff member.', (int) $member);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Staff member removed.')]);

        return back();
    }

    public function invite(Request $request, string $currentTeam): RedirectResponse
    {
        $hotel = currentHotel();
        abort_if($hotel === null, 404);

        Gate::authorize('inviteMember', $hotel);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('team_invitations', 'email')
                ->where(fn ($query) => $query->where('team_id', $hotel->id)->whereNull('accepted_at'))],
            'role' => ['required', Rule::enum(TeamRole::class), Rule::notIn([TeamRole::Owner->value])],
        ]);

        $invitation = DB::transaction(function () use ($hotel, $data, $request): TeamInvitation {
            /** @var TeamInvitation $invitation */
            $invitation = $hotel->invitations()->create([
                'email' => $data['email'],
                'role' => TeamRole::from($data['role']),
                'invited_by' => $request->user()?->id,
                'expires_at' => now()->addDays(3),
            ]);

            $this->audit($request, $hotel, 'staff.invited', 'Invited '.$invitation->email.' as '.$data['role'].'.');

            return $invitation;
        });

        Notification::route('mail', $invitation->email)
            ->notify(new TeamInvitationNotification($invitation));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent.')]);

        return back();
    }

    public function cancelInvitation(Request $request, string $currentTeam, string $invitation): RedirectResponse
    {
        $hotel = currentHotel();
        abort_if($hotel === null, 404);

        Gate::authorize('cancelInvitation', $hotel);

        $model = $hotel->invitations()->where('code', $invitation)->firstOrFail();
        $model->delete();

        $this->audit($request, $hotel, 'staff.invitation_cancelled', 'Cancelled invitation for '.$model->email.'.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation cancelled.')]);

        return back();
    }

    private function audit(Request $request, Team $hotel, string $action, string $description, ?int $memberId = null): void
    {
        AuditLog::create([
            'team_id' => $hotel->id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'description' => $description,
            'meta' => array_filter(['member_id' => $memberId]),
            'ip' => $request->ip(),
        ]);
    }
}
