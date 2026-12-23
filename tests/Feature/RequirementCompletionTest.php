<?php

namespace Tests\Feature;

use App\Models\Actor;
use App\Models\Criterion;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\Unknown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RequirementCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_reopens_only_completed_requirements_with_unmet_criteria(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $feature = Feature::factory()->for(Project::factory())->create();
        $unmet = Requirement::factory()->for($feature)->create(['blocked_reason' => null]);
        $met = Requirement::factory()->for($feature)->create(['blocked_reason' => null]);
        $without_criteria = Requirement::factory()->for($feature)->create(['blocked_reason' => null]);
        $deleted_criterion = Requirement::factory()->for($feature)->create(['blocked_reason' => null]);
        Criterion::factory()->for($unmet)->create(['is_complete' => false]);
        Criterion::factory()->for($met)->create(['is_complete' => true]);
        Criterion::factory()->for($deleted_criterion)->create(['is_complete' => false])->delete();
        $this->travel(1)->minutes();
        $migration = require database_path('migrations/2026_12_14_224006_replace_completed_at_with_is_verified_on_requirements_table.php');
        $activity_migration = require database_path('migrations/2026_12_22_211049_drop_activity_at_columns.php');
        $activity_migration->down();
        $migration->down();
        DB::table('requirements')->update(['activity_at' => now()->subMinute(), 'completed_at' => now()]);
        $history = $unmet->fresh()->getHistory()->toArray();

        (require database_path('migrations/2026_12_09_131957_reopen_requirements_with_unmet_criteria.php'))->up();
        $migration->up();
        $activity_migration->up();

        $this->assertFalse($unmet->fresh()->is_verified);
        $this->assertTrue($met->fresh()->is_verified);
        $this->assertTrue($without_criteria->fresh()->is_verified);
        $this->assertTrue($deleted_criterion->fresh()->is_verified);
        $this->assertSame($history, $unmet->fresh()->getHistory()->toArray());
    }

    public function test_creating_a_blocked_requirement_initializes_activity_without_completing_it(): void
    {
        $this->travelTo('2026-08-18 10:00:00');

        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['blocked_reason' => 'Waiting on access'])
            ->fresh();

        $this->assertNotNull($requirement->updated_at);
        $this->assertTrue($requirement->updated_at->equalTo(now()));
        $this->assertFalse($requirement->is_verified);
        $this->assertTrue($requirement->is_blocked);

        $this->travelBack();
    }

    public function test_a_criterion_edit_revokes_verification_even_in_the_same_second(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $requirement = Requirement::factory()->for(Feature::factory()->for(Project::factory()))
            ->create(['blocked_reason' => null]);
        $criterion = Criterion::factory()->for($requirement)->create(['is_complete' => true]);
        $requirement->refresh()->markVerified();
        $this->assertTrue($requirement->is_verified);

        $criterion->update(['name' => 'A new condition']);

        $this->assertFalse($requirement->fresh()->is_verified);
        $this->assertTrue($criterion->fresh()->is_complete);

        $activity = $requirement->updated_at;
        $this->travel(1)->minute();
        $criterion->update(['name' => 'Another change']);

        $requirement->refresh();
        $this->assertFalse($requirement->is_verified);
        $this->assertTrue($requirement->updated_at->equalTo($activity));
        $this->assertTrue($requirement->project->activity_at->equalTo(now()));
        $this->assertCount(1, $requirement->getHistory()->whereStrict('data.is_verified', true));
    }

    public function test_adding_an_unknown_and_removing_an_assignment_revoke_verification(): void
    {
        $project = Project::factory()->create();
        $requirement = Requirement::factory()->for(Feature::factory()->for($project))
            ->create(['blocked_reason' => null]);
        $actor = Actor::factory()->for($project)->create();
        $assignment = $requirement->assignments()->create(['actor_id' => $actor->id]);
        $requirement->refresh()->markVerified();

        Unknown::factory()->for($requirement)->create();
        $this->assertFalse($requirement->fresh()->is_verified);

        $requirement->refresh()->markVerified();
        $assignment->delete();
        $this->assertFalse($requirement->fresh()->is_verified);
    }

    public function test_reopening_a_requirement_clears_verification(): void
    {
        $this->travelTo('2026-08-18 10:00:00');

        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['blocked_reason' => null]);

        $this->travelTo('2026-08-18 10:01:00');
        $requirement->markVerified();
        $this->travel(1)->minute();
        $requirement->markUnverified();

        $this->assertFalse($requirement->fresh()->is_verified);
        $this->assertTrue($requirement->fresh()->updated_at->equalTo(now()));

        $this->travelBack();
    }

    public function test_completing_a_draft_without_criteria_clears_draft_in_one_save(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['is_draft' => true, 'blocked_reason' => null]);

        $this->travelTo('2026-08-18 10:01:00');
        $requirement->markVerified();
        $requirement->refresh();

        $this->assertFalse($requirement->is_draft);
        $this->assertTrue($requirement->is_verified);
        $this->assertSame(now()->toJSON(), $requirement->updated_at->toJSON());
        $this->assertSame(0, $requirement->criteria()->count());

        $this->travelTo('2026-08-18 10:02:00');
        $requirement->update(['description' => 'More detail']);
        $this->assertFalse($requirement->fresh()->is_verified);
        $this->travelBack();
    }

    public function test_blocking_a_requirement_clears_verification(): void
    {
        $this->travelTo('2026-08-18 10:00:00');

        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['blocked_reason' => null]);

        $this->travelTo('2026-08-18 10:01:00');
        $requirement->markVerified();
        $requirement->update(['blocked_reason' => 'Waiting on access']);

        $this->assertFalse($requirement->fresh()->is_verified);

        $this->travelBack();
    }

}
