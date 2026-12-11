<?php

namespace Tests\Feature\Teams;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_member_roles_can_be_updated_by_owners()
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $team->members()->attach($member, ['role' => TeamRole::Receptionist->value]);

        $response = $this
            ->actingAs($owner)
            ->patch(route('teams.members.update', [$team, $member]), [
                'role' => TeamRole::Manager->value,
            ]);

        $response->assertRedirect(route('teams.edit', $team));

        $this->assertEquals(
            TeamRole::Manager->value,
            $team->members()->where('user_id', $member->id)->first()->pivot->role->value,
        );
    }

    public function test_team_member_roles_cannot_be_updated_by_non_owners()
    {
        $owner = User::factory()->create();
        $receptionist = User::factory()->create();
        $member = User::factory()->create();
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $team->members()->attach($receptionist, ['role' => TeamRole::Receptionist->value]);
        $team->members()->attach($member, ['role' => TeamRole::Waiter->value]);

        $response = $this
            ->actingAs($receptionist)
            ->patch(route('teams.members.update', [$team, $member]), [
                'role' => TeamRole::Manager->value,
            ]);

        $response->assertForbidden();
    }

    public function test_team_members_can_be_removed_by_owners()
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $team->members()->attach($member, ['role' => TeamRole::Receptionist->value]);

        $response = $this
            ->actingAs($owner)
            ->delete(route('teams.members.destroy', [$team, $member]));

        $response->assertRedirect(route('teams.edit', $team));

        $this->assertFalse($member->fresh()->belongsToTeam($team));
    }

    public function test_team_members_cannot_be_removed_by_non_owners()
    {
        $owner = User::factory()->create();
        $receptionist = User::factory()->create();
        $member = User::factory()->create();
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $team->members()->attach($receptionist, ['role' => TeamRole::Receptionist->value]);
        $team->members()->attach($member, ['role' => TeamRole::Waiter->value]);

        $response = $this
            ->actingAs($receptionist)
            ->delete(route('teams.members.destroy', [$team, $member]));

        $response->assertForbidden();
    }

    public function test_team_owner_cannot_be_removed()
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $response = $this
            ->actingAs($owner)
            ->delete(route('teams.members.destroy', [$team, $owner]));

        $response->assertForbidden();

        $this->assertTrue($owner->fresh()->belongsToTeam($team));
    }

    public function test_team_member_role_cannot_be_set_to_owner()
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $team->members()->attach($member, ['role' => TeamRole::Receptionist->value]);

        $response = $this
            ->actingAs($owner)
            ->patch(route('teams.members.update', [$team, $member]), [
                'role' => TeamRole::Owner->value,
            ]);

        $response->assertSessionHasErrors('role');

        $this->assertEquals(
            TeamRole::Receptionist->value,
            $team->members()->where('user_id', $member->id)->first()->pivot->role->value,
        );
    }

    public function test_removed_member_current_team_is_set_to_personal_team()
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $personalTeam = $member->personalTeam();
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $team->members()->attach($member, ['role' => TeamRole::Receptionist->value]);

        $member->update(['current_team_id' => $team->id]);

        $this
            ->actingAs($owner)
            ->delete(route('teams.members.destroy', [$team, $member]));

        $this->assertEquals($personalTeam->id, $member->fresh()->current_team_id);
    }

    public function test_hotel_manager_can_change_roles_and_remove_staff()
    {
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $waiter = User::factory()->create();
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $team->members()->attach($manager, ['role' => TeamRole::Manager->value]);
        $team->members()->attach($waiter, ['role' => TeamRole::Waiter->value]);

        $this
            ->actingAs($manager)
            ->patch(route('teams.members.update', [$team, $waiter]), [
                'role' => TeamRole::Cashier->value,
            ])
            ->assertRedirect(route('teams.edit', $team));

        $this->assertEquals(
            TeamRole::Cashier->value,
            $team->members()->where('user_id', $waiter->id)->first()->pivot->role->value,
        );

        $this
            ->actingAs($manager)
            ->delete(route('teams.members.destroy', [$team, $waiter]))
            ->assertRedirect(route('teams.edit', $team));

        $this->assertFalse($waiter->fresh()->belongsToTeam($team));
    }

    public function test_ownership_can_be_transferred_to_another_member(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $team = Team::factory()->create(['is_personal' => false]);

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $team->members()->attach($member, ['role' => TeamRole::Manager->value]);

        $this->actingAs($owner)
            ->post(route('teams.members.transfer-ownership', [$team, $member]))
            ->assertRedirect(route('teams.edit', $team));

        $this->assertEquals(
            TeamRole::Owner->value,
            $team->members()->where('user_id', $member->id)->first()->pivot->role->value,
        );
        $this->assertEquals(
            TeamRole::Manager->value,
            $team->members()->where('user_id', $owner->id)->first()->pivot->role->value,
        );

        $this->actingAs($member)
            ->post(route('teams.members.transfer-ownership', [$team, $owner]))
            ->assertRedirect(route('teams.edit', $team));
    }

    public function test_staff_management_page_uses_settings_route(): void
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $this->actingAs($owner)
            ->get(route('settings.staff.index', $team->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/staff/index'));
    }
}
