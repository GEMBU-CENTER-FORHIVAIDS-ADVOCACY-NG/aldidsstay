<?php

namespace App\Http\Controllers\Teams;

use App\Actions\Teams\CreateTeam;
use App\Enums\RoomStatus;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teams\DeleteTeamRequest;
use App\Http\Requests\Teams\SaveTeamRequest;
use App\Models\Membership;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\RestaurantTable;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    /**
     * Display a listing of the user's teams.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $teams = $user->toUserTeams(includeCurrent: true);

        $perPage = 12;
        $page = max(1, (int) $request->integer('page', 1));
        $items = $teams->forPage($page, $perPage)->values();
        $paginator = new LengthAwarePaginator(
            $items,
            $teams->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('teams/index', [
            'teamList' => $paginator,
        ]);
    }

    /**
     * Store a newly created team.
     */
    public function store(SaveTeamRequest $request, CreateTeam $createTeam): RedirectResponse
    {
        Gate::authorize('create', Team::class);

        $limit = (int) config('hotel.max_hotels_per_owner', 0);
        $user = $request->user();

        if ($limit > 0 && ! $user->isSuperAdmin()) {
            $owned = $user->teams()
                ->wherePivot('role', TeamRole::Owner->value)
                ->where('teams.is_personal', false)
                ->count();

            abort_if($owned >= $limit, 422, 'You have reached the maximum number of hotels for your account.');
        }

        $team = $createTeam->handle($user, $request->validated('name'));

        if ($request->boolean('starter_data')) {
            hotelContext()->set($team);

            $roomType = RoomType::create([
                'team_id' => $team->id,
                'name' => 'Standard Room',
                'slug' => 'standard-room',
                'description' => 'A comfortable standard room.',
                'base_price' => 50000,
                'capacity' => 2,
                'bed_type' => 'Queen',
                'is_active' => true,
            ]);
            Room::create([
                'team_id' => $team->id,
                'room_type_id' => $roomType->id,
                'number' => '101',
                'floor' => '1',
                'status' => RoomStatus::Available,
            ]);
            $category = MenuCategory::create([
                'team_id' => $team->id,
                'name' => 'Mains',
                'slug' => 'mains',
                'sort_order' => 10,
                'is_active' => true,
            ]);
            MenuItem::create([
                'team_id' => $team->id,
                'category_id' => $category->id,
                'name' => "Chef's Special",
                'slug' => 'chefs-special',
                'description' => 'Our chef recommends trying this signature dish.',
                'price' => 8000,
                'is_available' => true,
                'dietary_tags' => [],
            ]);
            RestaurantTable::create([
                'team_id' => $team->id,
                'name' => 'T1',
                'capacity' => 4,
                'is_active' => true,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team created.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }

    /**
     * Show the team edit page.
     */
    public function edit(Request $request, Team $team): Response
    {
        Gate::authorize('view', $team);

        $user = $request->user();

        abort_unless(
            $user->isSuperAdmin() || collect([
                \App\Enums\TeamPermission::UpdateTeam,
                \App\Enums\TeamPermission::AddMember,
                \App\Enums\TeamPermission::UpdateMember,
                \App\Enums\TeamPermission::RemoveMember,
                \App\Enums\TeamPermission::CreateInvitation,
                \App\Enums\TeamPermission::CancelInvitation,
            ])->contains(fn (\App\Enums\TeamPermission $permission) => $user->hasTeamPermission($team, $permission)),
            403,
            'You do not have permission to manage this hotel’s settings.',
        );

        $members = $team->members()->get()->map(function (User $member) {
            /** @var Membership $membership */
            $membership = $member->getRelation('pivot');

            return [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'avatar' => $member->avatar ?? null,
                'role' => $membership->role->value,
                'role_label' => $membership->role->label(),
            ];
        });

        $perPage = 12;
        $page = max(1, (int) $request->integer('page', 1));
        $members = new LengthAwarePaginator(
            $members->forPage($page, $perPage)->values(),
            $members->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('teams/edit', [
            'team' => [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
                'isPersonal' => $team->is_personal,
                'description' => $team->description,
                'address' => $team->address,
                'city' => $team->city,
                'state' => $team->state,
                'country' => $team->country,
                'phone' => $team->phone,
                'email' => $team->email,
                'website' => $team->website,
                'timezone' => $team->timezone ?: config('hotel.timezone'),
                'currency' => $team->currency ?: config('hotel.currency'),
                'starRating' => $team->star_rating,
                'status' => $team->status->value,
                'taxPercent' => $team->tax_percent ?? config('hotel.tax_percent'),
                'showTax' => (bool) ($team->show_tax ?? true),
                'serviceChargePercent' => $team->service_charge_percent ?? config('hotel.service_charge_percent'),
                'showServiceCharge' => (bool) ($team->show_service_charge ?? true),
                'checkInTime' => $team->check_in_time ? substr((string) $team->check_in_time, 0, 5) : config('hotel.check_in_time'),
                'checkOutTime' => $team->check_out_time ? substr((string) $team->check_out_time, 0, 5) : config('hotel.check_out_time'),
                'policies' => $team->policies,
                'seoTitle' => $team->seo_title,
                'seoDescription' => $team->seo_description,
                'primaryColor' => $team->primary_color,
                'isPublic' => $team->is_public,
            ],
            'members' => $members,
            'invitations' => $team->invitations()
                ->whereNull('accepted_at')
                ->get()
                ->map(fn ($invitation) => [
                    'code' => $invitation->code,
                    'email' => $invitation->email,
                    'role' => $invitation->role->value,
                    'role_label' => $invitation->role->label(),
                    'created_at' => $invitation->created_at->toISOString(),
                ]),
            'teamPermissions' => $user->toTeamPermissions($team),
            'availableRoles' => TeamRole::assignable(),
        ]);
    }

    /**
     * Update the specified team.
     */
    public function update(SaveTeamRequest $request, Team $team): RedirectResponse
    {
        Gate::authorize('update', $team);

        $fields = [
            'name', 'description', 'address', 'city', 'state', 'country',
            'phone', 'email', 'website', 'timezone', 'currency', 'star_rating',
            'status', 'tax_percent', 'show_tax', 'service_charge_percent', 'show_service_charge', 'check_in_time',
            'check_out_time', 'policies', 'seo_title', 'seo_description',
            'primary_color', 'is_public',
        ];

        $team = DB::transaction(function () use ($request, $team, $fields) {
            $team = Team::whereKey($team->id)->lockForUpdate()->firstOrFail();

            $attributes = $request->safe()->only($fields);
            $attributes['show_tax'] = $request->boolean('show_tax');
            $attributes['show_service_charge'] = $request->boolean('show_service_charge');
            $team->update($attributes);

            return $team;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team updated.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }

    /**
     * Switch the user's current team.
     */
    public function switch(Request $request, Team $team): RedirectResponse
    {
        abort_unless($request->user()->belongsToTeam($team), 403);

        $request->user()->switchTeam($team);

        return back();
    }

    /**
     * Leave the specified team.
     */
    public function leave(Request $request, Team $team): RedirectResponse
    {
        Gate::authorize('leave', $team);

        $user = $request->user();

        $fallbackTeam = $user->isCurrentTeam($team)
            ? $user->fallbackTeam($team)
            : null;

        $team->memberships()
            ->where('user_id', $user->id)
            ->delete();

        if ($fallbackTeam) {
            $user->switchTeam($fallbackTeam);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('You left the team ":name"', ['name' => $team->name])]);

        return to_route('teams.index');
    }

    /**
     * Delete the specified team.
     */
    public function destroy(DeleteTeamRequest $request, Team $team): RedirectResponse
    {
        $user = $request->user();
        $fallbackTeam = $user->isCurrentTeam($team)
            ? $user->fallbackTeam($team)
            : null;

        DB::transaction(function () use ($user, $team) {
            User::where('current_team_id', $team->id)
                ->where('id', '!=', $user->id)
                ->each(fn (User $affectedUser) => $affectedUser->switchTeam($affectedUser->personalTeam()));

            $team->invitations()->delete();
            $team->memberships()->delete();
            $team->delete();
        });

        if ($fallbackTeam) {
            $user->switchTeam($fallbackTeam);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team deleted.')]);

        return to_route('teams.index');
    }
}
