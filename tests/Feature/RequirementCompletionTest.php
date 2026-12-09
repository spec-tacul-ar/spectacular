<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\Criterion;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        foreach ([$unmet, $met, $without_criteria, $deleted_criterion] as $requirement) {
            $requirement->fresh()->complete();
        }
        $history = $unmet->fresh()->getHistory()->all();

        (require database_path('migrations/2026_12_09_131957_reopen_requirements_with_unmet_criteria.php'))->up();

        $this->assertNull($unmet->fresh()->completed_at);
        $this->assertTrue($met->fresh()->is_complete);
        $this->assertTrue($without_criteria->fresh()->is_complete);
        $this->assertTrue($deleted_criterion->fresh()->is_complete);
        $this->assertSame($history, $unmet->fresh()->getHistory()->all());
    }

    public function test_creating_a_blocked_requirement_initializes_activity_without_completing_it(): void
    {
        $this->travelTo('2026-08-18 10:00:00');

        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['blocked_reason' => 'Waiting on access'])
            ->fresh();

        $this->assertNotNull($requirement->activity_at);
        $this->assertTrue($requirement->activity_at->equalTo(now()));
        $this->assertNull($requirement->completed_at);
        $this->assertTrue($requirement->is_blocked);
        $this->assertFalse($requirement->is_complete);

        $this->travelBack();
    }

    public function test_completion_is_based_on_completed_at_being_after_activity_at(): void
    {
        $this->travelTo('2026-08-18 10:00:00');

        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['blocked_reason' => null]);
        $criterion = Criterion::factory()->for($requirement)->create(['is_complete' => true]);

        $this->assertFalse($requirement->fresh()->is_complete);

        $requirement->forceFill([
            'completed_at' => $requirement->fresh()->activity_at,
        ])->saveQuietly();

        $this->assertFalse($requirement->fresh()->is_complete);

        $this->travelTo('2026-08-18 10:01:00');
        $requirement->fresh()->complete();

        $completed = $requirement->fresh();

        $this->assertTrue($completed->is_complete);
        $this->assertTrue($completed->completed_at->isAfter($completed->activity_at));

        $this->travelTo('2026-08-18 10:02:00');
        $criterion->update(['is_complete' => false]);

        $this->assertFalse($requirement->fresh()->is_complete);

        $this->travelBack();
    }

    public function test_reopening_a_requirement_clears_completed_at(): void
    {
        $this->travelTo('2026-08-18 10:00:00');

        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['blocked_reason' => null]);

        $this->travelTo('2026-08-18 10:01:00');
        $requirement->complete();
        $activityAt = $requirement->fresh()->activity_at;
        $requirement->reopen();

        $this->assertNull($requirement->fresh()->completed_at);
        $this->assertFalse($requirement->fresh()->is_complete);
        $this->assertTrue($requirement->fresh()->activity_at->equalTo($activityAt));

        $this->travelBack();
    }

    public function test_completing_a_draft_without_criteria_clears_draft_in_one_save(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['is_draft' => true, 'blocked_reason' => null]);
        $activity_at = $requirement->activity_at->toJSON();

        $this->travelTo('2026-08-18 10:01:00');
        $requirement->complete();
        $requirement->refresh();

        $this->assertFalse($requirement->is_draft);
        $this->assertTrue($requirement->is_complete);
        $this->assertSame($activity_at, $requirement->activity_at->toJSON());
        $this->assertSame(now()->toJSON(), $requirement->completed_at->toJSON());
        $this->assertSame(0, $requirement->criteria()->count());

        $this->travelTo('2026-08-18 10:02:00');
        $requirement->update(['description' => 'More detail']);
        $this->assertFalse($requirement->fresh()->is_complete);
        $this->travelBack();
    }

    public function test_blocking_a_requirement_clears_completed_at(): void
    {
        $this->travelTo('2026-08-18 10:00:00');

        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create(['blocked_reason' => null]);

        $this->travelTo('2026-08-18 10:01:00');
        $requirement->complete();
        $requirement->update(['blocked_reason' => 'Waiting on access']);

        $this->assertNull($requirement->fresh()->completed_at);

        $this->travelBack();
    }

}
