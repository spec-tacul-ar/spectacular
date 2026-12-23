<?php

namespace Tests\Feature;

use App\Actions\Projects\GetChanges;
use App\Events\ProjectItemSaved;
use App\Models\Feature;
use App\Models\Project;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class ProjectHistoryPurgeTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_purge_keeps_the_exact_boundary_without_changing_project_metadata(): void
    {
        $this->travelTo('2026-01-01 10:00:00.999999');
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $project = $fixture['project'];
        $other = Project::factory()->create();
        $this->travelTo(now()->addMicrosecond());
        $cutoff = now();
        $fixture['criterion']->update(['name' => 'At cutoff']);
        $this->travelTo(now()->addMicrosecond());
        $fixture['criterion']->update(['name' => 'After cutoff']);
        $read_at = $fixture['participant']->fresh()->read_at;
        $updated_at = $project->fresh()->updated_at;
        $this->travel(7)->days();
        Event::fake([ProjectItemSaved::class]);

        $project->purgeHistoryBefore($cutoff->copy()->addMilliseconds(500)->setTimezone('Asia/Kathmandu'));
        $project->refresh();

        $this->assertTrue($project->history_starts_at->eq($cutoff));
        $this->assertSame(['10:00:01.000000', '10:00:01.000001'], $project->revisions->map(
            fn($revision) => $revision->timestamp->format('H:i:s.u'),
        )->all());
        $this->assertTrue($project->updated_at->eq($updated_at));
        $this->assertEquals($read_at, $fixture['participant']->fresh()->read_at);
        Event::assertNotDispatched(ProjectItemSaved::class);
        $this->assertSame(1, $other->revisions()->count());
        $this->assertNull($other->fresh()->history_starts_at);
        $changes = GetChanges::run($project, $cutoff->toISOString());
        $this->assertSame('After cutoff', $changes['criteria'][0]['name']);
    }

    public function test_changes_resume_before_the_first_retained_edit_but_rollback_does_not(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create();
        $this->travel(1)->day();
        $cutoff = now();
        $project->purgeHistoryBefore($cutoff);
        $project->refresh();
        $this->assertNull($project->activity_at);
        $this->assertSame([], GetChanges::run($project, $cutoff->toISOString()));

        $this->travel(1)->day();
        $project->update(['name' => 'First retained edit']);
        $changes = GetChanges::run($project, $cutoff->toISOString());
        $this->assertSame('First retained edit', $changes['project']['name']);

        $this->expectException(LogicException::class);
        $project->rollBackToTime($cutoff);
    }

    public function test_an_older_purge_cannot_reopen_discarded_history(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create();
        $stale = $project->fresh();
        $this->travel(2)->days();
        $project->purgeHistoryBefore(now());
        $stale->purgeHistoryBefore(now()->subDay());

        $this->assertTrue($project->fresh()->history_starts_at->eq(now()));
    }

    public function test_purging_leaves_pending_edits_untouched(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create(['name' => 'Original']);
        $project->name = 'Pending';
        $this->travel(1)->day();

        $project->purgeHistoryBefore(now());

        $this->assertSame(['name' => 'Pending'], $project->getDirty());
        $this->assertSame('Original', $project->fresh()->name);
    }

    public function test_a_future_cutoff_is_rejected(): void
    {
        $project = Project::factory()->create();
        $this->expectException(InvalidArgumentException::class);
        $project->purgeHistoryBefore(now()->addDay());
    }

    public function test_failed_cutoff_update_rolls_back_the_deletion(): void
    {
        $project = Project::factory()->create();
        $this->travel(1)->day();
        DB::listen(function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'update') && str_contains($query->sql, 'history_starts_at')) {
                throw new RuntimeException('Cutoff update failed');
            }
        });

        try {
            $project->purgeHistoryBefore(now());
            $this->fail('Expected the cutoff update to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Cutoff update failed', $exception->getMessage());
        }

        $this->assertSame(1, $project->revisions()->count());
        $this->assertNull($project->fresh()->history_starts_at);
    }

    public function test_migration_leaves_history_starts_at_null_for_all_existing_projects(): void
    {
        $migration = require database_path('migrations/2026_12_23_085327_add_history_starts_at_to_projects_table.php');
        $migration->down();
        $intact = Project::factory()->create();
        $partial = Project::factory()->create();
        $empty = Project::factory()->create();
        $partial->revisions()->delete();
        $empty->revisions()->delete();
        Feature::factory()->for($partial)->create();

        $migration->up();

        $this->assertNull($intact->fresh()->history_starts_at);
        $this->assertNull($partial->fresh()->history_starts_at);
        $this->assertNull($empty->fresh()->history_starts_at);
    }
}
