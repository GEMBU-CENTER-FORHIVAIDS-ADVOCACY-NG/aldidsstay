<?php

namespace App\Http\Controllers\Settings;

use App\Enums\TeamPermission;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Services\Roles\RolePermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoleSettingsController extends Controller
{
    public function __construct(private readonly RolePermissions $roles) {}

    public function edit(Request $request, Team $team): Response
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        return Inertia::render('settings/roles', [
            'team' => ['id' => $team->id, 'name' => $team->name, 'slug' => $team->slug],
            'roles' => $this->roles->matrix($team),
            'allPermissions' => collect(TeamPermission::cases())
                ->map(fn (TeamPermission $permission) => [
                    'value' => $permission->value,
                    'label' => $permission->label(),
                ])->values()->all(),
        ]);
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        $assignable = array_column(TeamRole::assignable(), 'value');

        $validated = $request->validate([
            'roles' => ['required', 'array'],
            'roles.*.role' => ['required', Rule::in($assignable)],
            'roles.*.permissions' => ['nullable', 'array'],
            'roles.*.permissions.*' => [Rule::enum(TeamPermission::class)],
        ]);

        $rolePermissions = [];

        foreach ($validated['roles'] as $row) {
            $permissions = $row['permissions'] ?? [];
            $rolePermissions[$row['role']] = is_array($permissions) ? $permissions : [];
        }

        $this->roles->save($team, $rolePermissions, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role permissions saved.')]);

        return back();
    }

    public function reset(Request $request, Team $team): RedirectResponse
    {
        $this->authorize($request->user(), $team);
        hotelContext()->set($team);

        $validated = $request->validate([
            'role' => ['nullable', Rule::in(array_column(TeamRole::assignable(), 'value'))],
        ]);

        $this->roles->reset(
            $team,
            isset($validated['role']) ? TeamRole::from($validated['role']) : null,
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role permissions reset to defaults.')]);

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
