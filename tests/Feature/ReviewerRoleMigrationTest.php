<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Collaboration;
use App\Models\Invitation;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReviewerRoleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_viewers_and_invitations_are_migrated_and_can_be_rolled_back(): void
    {
        $project = Project::factory()->create();
        $account = Account::factory()->create();
        $collaboration = Collaboration::factory()->for($project)->for($account)->create(['role' => Role::REVIEWER]);
        $invitation = Invitation::factory()->for($project)->for($account)->create(['role' => Role::REVIEWER]);
        $owner = Collaboration::factory()->for($project)->for(Account::factory())->create(['role' => Role::OWNER]);
        DB::table('collaborations')->where('id', $collaboration->id)->update(['role' => 'viewer']);
        DB::table('invitations')->where('id', $invitation->id)->update(['role' => 'viewer']);

        $migration = require database_path('migrations/2026_12_11_152929_rename_viewer_role_to_reviewer.php');
        $migration->up();

        $this->assertSame(Role::REVIEWER, $collaboration->fresh()->role);
        $this->assertSame(Role::REVIEWER, $invitation->fresh()->role);
        $this->assertSame(Role::OWNER, $owner->fresh()->role);

        $migration->down();

        $this->assertDatabaseHas('collaborations', ['id' => $collaboration->id, 'role' => 'viewer']);
        $this->assertDatabaseHas('invitations', ['id' => $invitation->id, 'role' => 'viewer']);
        $this->assertDatabaseHas('collaborations', ['id' => $owner->id, 'role' => 'owner']);
    }
}
