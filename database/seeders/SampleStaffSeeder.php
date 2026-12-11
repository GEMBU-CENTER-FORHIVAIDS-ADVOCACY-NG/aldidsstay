<?php

namespace Database\Seeders;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Sample staff accounts for every role — password is "password" for all.
 *
 * Idempotent: existing users/memberships are reused, so this can be run
 * against a database that already has hotels (e.g. `db:seed --class=SampleStaffSeeder`).
 */
class SampleStaffSeeder extends Seeder
{
    public function run(): void
    {
        $staff = [
            ['name' => 'Hotel Owner', 'email' => 'owner@example.com', 'role' => TeamRole::Owner],
            ['name' => 'Hotel Manager', 'email' => 'manager@example.com', 'role' => TeamRole::Manager],
            ['name' => 'Hotel Receptionist', 'email' => 'receptionist@example.com', 'role' => TeamRole::Receptionist],
            ['name' => 'Hotel Waiter', 'email' => 'waiter@example.com', 'role' => TeamRole::Waiter],
            ['name' => 'Hotel Cashier', 'email' => 'cashier@example.com', 'role' => TeamRole::Cashier],
            ['name' => 'Hotel Kitchen', 'email' => 'kitchen@example.com', 'role' => TeamRole::Kitchen],
            ['name' => 'Hotel Housekeeper', 'email' => 'housekeeper@example.com', 'role' => TeamRole::Housekeeping],
        ];

        $hotels = Team::query()->where('is_personal', false)->get();

        foreach ($staff as $attributes) {
            $user = User::query()->firstOrCreate(
                ['email' => $attributes['email']],
                [
                    'name' => $attributes['name'],
                    'password' => Hash::make('password'),
                    'email_verified_at' => now(),
                ],
            );

            foreach ($hotels as $hotel) {
                $alreadyMember = $hotel->members()
                    ->where('users.id', $user->id)
                    ->exists();

                if (! $alreadyMember) {
                    $hotel->members()->attach($user, ['role' => $attributes['role']->value]);
                }
            }

            if ($hotels->isNotEmpty() && ($user->currentTeam === null || $user->currentTeam->is_personal)) {
                $user->switchTeam($hotels->first());
            }
        }
    }
}
