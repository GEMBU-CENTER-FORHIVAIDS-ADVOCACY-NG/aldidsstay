<?php

namespace App\Services\Roles;

use App\Enums\TeamPermission;
use App\Enums\TeamRole;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Per-hotel role permission overrides.
 *
 * Defaults come from the TeamRole enum. A hotel owner/manager can replace a
 * non-owner role's permission set from Settings → Roles & permissions; the
 * override is stored in the hotel's settings table and consulted by
 * HasTeams::hasTeamPermission() (the single authorization chokepoint).
 * The Owner role always has every permission and cannot be customized.
 */
class RolePermissions
{
    private const CACHE_MINUTES = 10;

    /** @return array<string, array<int, string>> role value => permission values (enum defaults) */
    public function defaults(): array
    {
        $result = [];

        foreach (TeamRole::cases() as $role) {
            $result[$role->value] = array_map(
                fn (TeamPermission $permission) => $permission->value,
                $role->permissions(),
            );
        }

        return $result;
    }

    /** @return array<string, array<int, string>> Stored overrides only: role value => permission values */
    public function overrides(Team $hotel): array
    {
        return Cache::remember(
            hotelCacheKey('roles:permissions', $hotel),
            now()->addMinutes(self::CACHE_MINUTES),
            function () use ($hotel): array {
                $rows = Setting::withoutHotelScope()
                    ->where('team_id', $hotel->id)
                    ->where('key', 'like', 'roles.permissions.%')
                    ->get();

                $overrides = [];

                foreach ($rows as $row) {
                    $role = substr((string) $row->key, strlen('roles.permissions.'));

                    if (TeamRole::tryFrom($role) !== null && is_array($row->value)) {
                        $expanded = [];

                        foreach ($row->value as $value) {
                            // Legacy single payment permission maps to both successors.
                            if ($value === 'payment:take') {
                                $expanded[] = TeamPermission::TakeHotelPayments->value;
                                $expanded[] = TeamPermission::TakeRestaurantPayments->value;
                            } elseif (is_string($value) && TeamPermission::tryFrom($value) !== null) {
                                $expanded[] = $value;
                            }
                        }

                        $overrides[$role] = array_values(array_unique($expanded));
                    }
                }

                return $overrides;
            },
        );
    }

    /** @return array<int, string> Effective permission values for a role in this hotel */
    public function permissionsFor(Team $hotel, TeamRole $role): array
    {
        if ($role === TeamRole::Owner) {
            return array_map(fn (TeamPermission $permission) => $permission->value, TeamPermission::cases());
        }

        return $this->overrides($hotel)[$role->value]
            ?? $this->defaults()[$role->value]
            ?? [];
    }

    public function hasPermission(Team $hotel, TeamRole $role, TeamPermission $permission): bool
    {
        return in_array($permission->value, $this->permissionsFor($hotel, $role), true);
    }

    /**
     * @return array<int, array{value: string, label: string, permissions: array<int, string>, defaults: array<int, string>, customized: bool, locked: bool}>
     */
    public function matrix(Team $hotel): array
    {
        $overrides = $this->overrides($hotel);
        $defaults = $this->defaults();

        return collect(TeamRole::cases())
            ->map(fn (TeamRole $role) => [
                'value' => $role->value,
                'label' => $role->label(),
                'permissions' => $this->permissionsFor($hotel, $role),
                'defaults' => $defaults[$role->value] ?? [],
                'customized' => isset($overrides[$role->value]),
                'locked' => $role === TeamRole::Owner,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, array<int, string>>  $rolePermissions  role value => permission values
     */
    public function save(Team $hotel, array $rolePermissions, User $actor): void
    {
        $defaults = $this->defaults();

        foreach (TeamRole::assignable() as $assignable) {
            $role = $assignable['value'];

            if (! array_key_exists($role, $rolePermissions)) {
                continue;
            }

            $values = array_values(array_unique(array_filter(
                $rolePermissions[$role],
                fn ($value) => is_string($value) && TeamPermission::tryFrom($value) !== null,
            )));

            // Transferring ownership stays owner-only, whatever the matrix says.
            $values = array_values(array_filter(
                $values,
                fn (string $value) => $value !== TeamPermission::TransferOwnership->value,
            ));

            $key = 'roles.permissions.'.$role;

            if ($values === ($defaults[$role] ?? [])) {
                Setting::withoutHotelScope()
                    ->where('team_id', $hotel->id)
                    ->where('key', $key)
                    ->delete();
            } else {
                Setting::withoutHotelScope()->updateOrCreate(
                    ['team_id' => $hotel->id, 'key' => $key],
                    ['value' => $values],
                );
            }
        }

        Cache::forget(hotelCacheKey('roles:permissions', $hotel));

        AuditLog::create([
            'team_id' => $hotel->id,
            'user_id' => $actor->id,
            'action' => 'roles.permissions.updated',
            'description' => 'Updated role permissions for '.$hotel->name.'.',
            'meta' => ['roles' => array_keys($rolePermissions)],
            'ip' => request()->ip(),
        ]);
    }

    public function reset(Team $hotel, ?TeamRole $role, User $actor): void
    {
        $query = Setting::withoutHotelScope()
            ->where('team_id', $hotel->id)
            ->where('key', 'like', 'roles.permissions.%');

        if ($role !== null) {
            $query->where('key', 'roles.permissions.'.$role->value);
        }

        $query->delete();
        Cache::forget(hotelCacheKey('roles:permissions', $hotel));

        AuditLog::create([
            'team_id' => $hotel->id,
            'user_id' => $actor->id,
            'action' => 'roles.permissions.reset',
            'description' => 'Reset role permissions to defaults for '.$hotel->name.'.',
            'meta' => ['role' => $role?->value],
            'ip' => request()->ip(),
        ]);
    }
}
