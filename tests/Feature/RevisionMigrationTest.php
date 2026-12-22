<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Criterion;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\Revision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use JsonException;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class RevisionMigrationTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_12_19_213835_drop_history_columns.php'))->down();
    }

    public function test_rollback_restores_empty_history_columns(): void
    {
        $this->createProjectFixture();
        $migration = require database_path('migrations/2026_12_19_213835_drop_history_columns.php');
        $migration->up();
        $migration->down();

        foreach (['actors', 'assignments', 'criteria', 'features', 'projects', 'requirements', 'unknowns'] as $table) {
            $this->assertDatabaseHas($table, ['history' => null]);
        }
    }

    public function test_backfill_preserves_deleted_children_authors_and_item_order_on_retry(): void
    {
        $this->travelTo('2026-01-01 10:00:00');
        $fixture = Project::withoutEvents(fn() => $this->createProjectFixture());
        $project = $fixture['project'];
        $other = Project::factory()->create();
        $former_author = Account::factory()->create();
        $former_author->delete();
        $this->travel(2)->seconds();
        $fixture['criterion']->deleteQuietly();
        $fixture['requirement']->deleteQuietly();
        $fixture['feature']->deleteQuietly();
        DB::table('projects')->where('id', $project->id)->update([
            'history' => gzencode(json_encode([
                ['timestamp' => '2026-01-01T10:00:01Z', 'data' => ['archived_at' => null, 'updated_at' => '2026-01-01 10:00:00']],
                ['timestamp' => '2026-01-01T10:00:01.100000Z', 'data' => ['name' => 'Original', 'updated_at' => '2026-01-01 10:00:01']],
                ['timestamp' => '2026-01-01T10:00:01.100000Z', 'data' => ['name' => 'Second'], 'account_id' => $former_author->sqid],
                ['timestamp' => '2026-01-01T10:00:01.900000Z', 'data' => ['name' => 'Third'], 'account_id' => $fixture['account']->sqid, 'is_ai' => true],
            ], JSON_THROW_ON_ERROR)),
        ]);
        DB::table('criteria')->where('id', $fixture['criterion']->id)->update([
            'history' => gzencode(json_encode([
                ['timestamp' => '2026-01-01T10:00:01.500000Z', 'data' => ['name' => 'Ändern 🔧']],
                ['timestamp' => '2026-01-01T10:00:02Z', 'data' => ['deleted_at' => null]],
            ], JSON_THROW_ON_ERROR)),
        ]);

        $migration = require database_path('migrations/2026_12_19_213834_migrate_history_to_revisions.php');
        $migration->up();
        $migration->up();
        (require database_path('migrations/2026_12_19_213835_drop_history_columns.php'))->up();

        $this->assertDatabaseCount('revisions', 13);
        $this->assertSame($other->id, Revision::where('project_id', $other->id)->sole()->revisionable_id);
        $rows = $project->revisions()->get();
        $this->assertEqualsCanonicalizing(
            ['project', 'actor', 'feature', 'requirement', 'assignment', 'criterion', 'unknown'],
            $rows->whereNull('data')->pluck('revisionable_type')->all(),
        );

        $this->assertTrue($rows->where('revisionable_type', 'project')->first()->timestamp->equalTo($project->created_at));

        $changes = $rows->whereNotNull('data');
        $this->assertSame(['project', 'project', 'criterion', 'project', 'criterion'], $changes->pluck('revisionable_type')->all());
        $project_changes = $changes->where('revisionable_type', 'project');
        $this->assertSame(['name' => 'Original'], $project_changes->first()->data);
        $this->assertSame(['Original', 'Second', 'Third'], $project_changes->pluck('data.name')->all());
        $this->assertSame([null, null, $fixture['account']->sqid], $project_changes->pluck('account_sqid')->all());
        $this->assertSame([false, false, true], $project_changes->pluck('is_ai')->all());
        $this->assertSame('2026-01-01T10:00:01.900000Z', $project_changes->last()->timestamp->toISOString());
        $this->assertSame([['name' => 'Ändern 🔧'], ['deleted_at' => null]], $changes->where('revisionable_type', 'criterion')->pluck('data')->all());

        // Criteria are imported before projects, so the later deletion has a lower ID.
        $criterion = $fixture['criterion'];
        $checkpoint = $project_changes->last();
        $this->assertLessThan($checkpoint->id, $changes->where('revisionable_type', 'criterion')->last()->id);
        $criterion->rollBackToRevision($checkpoint->id);
        $this->assertFalse($criterion->trashed());

        $project->rollBackToTime($project->created_at);
        $this->assertSame('Original', $project->name);
    }

    public function test_backfill_keeps_nested_items_with_their_project_in_id_order(): void
    {
        $this->freezeSecond();
        $first = $this->createProjectFixture();
        $criteria = Criterion::factory()->for($first['requirement'])->count(99)->create();
        $second = $this->createProjectFixture();

        (require database_path('migrations/2026_12_19_213834_migrate_history_to_revisions.php'))->up();

        $ids = Revision::where('project_id', $first['project']->id)
            ->where('revisionable_type', 'criterion')
            ->orderBy('id')
            ->pluck('revisionable_id');

        $this->assertSame([$first['criterion']->id, ...$criteria->modelKeys()], $ids->all());
        $this->assertSame($second['project']->id, Revision::where('revisionable_type', 'criterion')
            ->where('revisionable_id', $second['criterion']->id)->sole()->project_id);
    }

    public function test_force_deleting_a_project_removes_its_contents_and_revisions(): void
    {
        $fixture = Project::withoutEvents(fn() => $this->createProjectFixture());
        $project = $fixture['project'];
        $invitation = Invitation::factory()->for($project)->for($fixture['account'])->create();
        $other = Project::factory()->create();
        (require database_path('migrations/2026_12_19_213834_migrate_history_to_revisions.php'))->up();

        $this->assertDatabaseCount('revisions', 8);
        $project->forceDelete();

        $this->assertModelMissing($project);
        $this->assertModelMissing($fixture['participant']);
        $this->assertModelMissing($invitation);
        $this->assertModelMissing($fixture['feature']);
        $this->assertModelMissing($fixture['projectActor']);
        $this->assertSame($other->id, Revision::sole()->project_id);
    }

    public function test_malformed_history_stops_the_backfill_and_leaves_the_source_intact(): void
    {
        $project = Project::factory()->create();
        $invalid = gzencode('invalid JSON');
        DB::table('projects')->where('id', $project->id)->update(['history' => $invalid]);

        try {
            (require database_path('migrations/2026_12_19_213834_migrate_history_to_revisions.php'))->up();
            $this->fail('Malformed history was accepted.');
        } catch (JsonException) {
            $this->assertSame($invalid, DB::table('projects')->where('id', $project->id)->value('history'));
        }
    }
}
