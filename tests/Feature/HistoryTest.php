<?php

namespace Tests\Feature;

use App\Http\Resources\RevisionResource;
use App\Models\Account;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use LogicException;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    public function test_projects_create_revisions_on_update(): void
    {
        $project = Project::factory()->create(['name' => 'Old Name']);

        $project->name = 'New Name';
        $project->save();

        $this->assertCount(1, $project->getHistory());
        $this->assertEquals(['name' => 'Old Name'], $project->getHistory()->last()->data);
    }

    public function test_project_activity_is_null_after_purging_history_until_the_next_revision(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create();
        $this->travel(1)->minute();
        $project->update(['name' => 'Edited']);
        $project->revisions()->delete();

        $this->assertNull($project->activity_at);

        $this->travel(1)->minute();
        Feature::factory()->for($project)->create();

        $this->assertTrue($project->activity_at->equalTo(now()));
    }

    public function test_preloaded_null_activity_does_not_trigger_an_extra_query(): void
    {
        $project = Project::factory()->create();
        $project->revisions()->delete();
        $project = Project::withMax('revisions as activity_at', 'timestamp')->findOrFail($project->id);

        $this->expectsDatabaseQueryCount(0);
        $this->assertNull($project->activity_at);
    }

    public function test_history_ignores_archive_and_update_timestamps(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create(['name' => 'Original']);
        $activity = $project->activity_at;
        $this->travel(1)->second();
        $project->archive();
        $this->travel(1)->second();
        $project->restore();
        $this->travel(1)->second();
        $project->touch();

        $this->assertCount(1, $project->history);
        $this->assertTrue($project->activity_at->equalTo($activity));

        $this->travel(1)->second();
        $project->name = 'Edited';
        $project->archive();

        $this->assertSame(['name' => 'Original'], $project->getHistory()->sole()->data);
    }

    public function test_features_exclude_updated_at_by_default(): void
    {
        $feature = Feature::factory()->for(Project::factory())->create(['name' => 'Original']);
        $this->travel(1)->second();
        $feature->update(['name' => 'Edited']);

        $this->assertSame(['name' => 'Original'], $feature->getHistory()->sole()->data);
    }

    public function test_revision_resource_returns_sqids_and_author_metadata(): void
    {
        $account = Account::factory()->create();
        $project = Project::factory()->create(['name' => 'Old Name']);

        $this->actingAs($account);

        $project->update(['name' => 'New Name']);

        $revision = $project->getHistory()->sole();

        $this->assertSame($account->id, $revision->account_id);
        $this->assertSame([
            'id' => $revision->sqid,
            'timestamp' => $revision->timestamp->toISOString(),
            'account_id' => $account->sqid,
            'is_ai' => false,
            'data' => ['name' => 'Old Name'],
        ], RevisionResource::make($revision)->resolve());
    }

    public function test_revisions_without_an_authenticated_user_store_null_account_id(): void
    {
        $project = Project::factory()->create(['name' => 'Old Name']);

        $project->update(['name' => 'New Name']);

        $revision = $project->getHistory()->last();

        $this->assertNull($revision->account_id);
        $this->assertFalse($revision->is_ai);
    }

    public function test_history_serializes_only_historical_attributes_with_model_casts(): void
    {
        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();
        $requirement = Requirement::factory()->for($feature)->create();

        $revision = $requirement->history()->create([
            'data' => [
                'feature_id' => $feature->id,
                'is_draft' => 0,
                'is_verified' => 1,
                'blocked_reason' => null,
            ],
            'is_ai' => false,
            'project_id' => $project->id,
            'timestamp' => now(),
        ]);

        $this->expectsDatabaseQueryCount(0);

        $this->assertSame([
            'feature_id' => $feature->sqid,
            'is_draft' => false,
            'is_verified' => true,
            'blocked_reason' => null,
        ], RevisionResource::make($revision)->resolve()['data']);
    }

    public function test_history_compares_checkpoints_as_instants_across_timezones(): void
    {
        $this->travelTo('2026-01-01 10:00:00');
        $project = Project::factory()->create(['name' => 'Original']);
        $project->update(['name' => 'First']);
        $this->travel(1)->minutes();
        $project->update(['name' => 'Second']);

        foreach (['2026-01-01T10:00:00Z', '2026-01-01T12:00:00+02:00', '2026-01-01T05:00:00-05:00'] as $since) {
            $history = $project->getHistory($since);
            $this->assertCount(1, $history);
            $this->assertSame('First', $history->first()->data['name']);
        }

        $this->assertCount(2, $project->getHistory('2026-01-01T11:59:59.999999+02:00'));
        $this->assertCount(0, $project->getHistory('2026-01-01T12:01:00+02:00'));
    }

    public function test_creation_is_recorded_without_exposing_revisions_in_item_responses(): void
    {
        $account = Account::factory()->create();
        $this->actingAs($account);
        $project = Project::factory()->create();

        $revision = $project->revisions->sole();
        $this->assertTrue($revision->revisionable->is($project));
        $this->assertSame($project->id, $revision->project_id);
        $this->assertSame($account->id, $revision->account_id);
        $this->assertNull($revision->data);
        $this->assertNull(RevisionResource::make($revision)->resolve()['data']);
        $this->assertEmpty($project->getHistory());
        $this->assertArrayNotHasKey('revisions', $project->toArray());

        $account->delete();
        $this->assertNull($revision->fresh()->account_id);
        $project->forceDelete();
        $this->assertModelMissing($revision);
    }

    public function test_project_history_and_rollback_exclude_child_revisions(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create(['name' => 'Project']);
        $feature = Feature::factory()->for($project)->create(['name' => 'Feature']);
        $checkpoint = now();
        $this->travel(1)->second();
        $feature->update(['name' => 'Edited feature']);

        $this->assertCount(3, $project->revisions);
        $this->assertCount(1, $project->history);
        $this->assertArrayNotHasKey('history', $project->toArray());
        $this->assertEmpty($project->getHistory());
        $project->rollBackToTime($checkpoint);
        $this->assertSame('Project', $project->name);
    }

    public function test_history_and_rollback_distinguish_changes_one_microsecond_apart(): void
    {
        $this->travelTo('2026-01-01 10:00:00.123456');
        $project = Project::factory()->create(['name' => 'Original']);
        $project->update(['name' => 'Selected']);
        $checkpoint = now();
        $this->travelTo($checkpoint->copy()->addMicrosecond());
        $project->update(['name' => 'Later']);
        Feature::factory()->for($project)->create();

        $revision = $project->getHistory($checkpoint->toISOString())->sole();
        $this->assertSame('2026-01-01T10:00:00.123457Z', $revision->timestamp->toISOString());

        $project->rollBackToTime($checkpoint, ['features']);
        $this->assertSame('Selected', $project->name);
        $this->assertEmpty($project->features);
    }

    public function test_updates_in_the_same_second_roll_back_in_reverse_id_order(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create(['name' => 'Original']);
        $checkpoint = now();
        $this->travel(1)->second();
        $project->update(['name' => 'First']);
        $project->update(['name' => 'Second']);

        $this->assertSame(['Original', 'First'], $project->getHistory()->pluck('data.name')->all());
        $project->rollBackToTime($checkpoint);
        $this->assertSame('Original', $project->name);
    }

    public function test_revision_data_is_stored_as_json(): void
    {
        $description = '<p>Crème brûlée 🍮</p>';
        $project = Project::factory()->create(['description' => $description]);
        $project->update(['description' => 'Second']);

        $revision = $project->revisions()->whereNotNull('data')->firstOrFail();
        $this->assertSame($description, $revision->data['description']);
        $this->assertSame($revision->data, json_decode($revision->getRawOriginal('data'), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_projects_loaded_without_history_preserve_existing_revisions_on_update(): void
    {
        $project = Project::factory()->create(['name' => 'First Name']);

        $project->update(['name' => 'Second Name']);

        Project::find($project->id)->update(['name' => 'Third Name']);

        $this->assertSame(['First Name', 'Second Name'], $project->getHistory()->pluck('data.name')->all());
    }

    public function test_features_create_revisions_on_delete(): void
    {
        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();

        $feature->delete();

        $this->assertEquals(['deleted_at' => null], $feature->getHistory()->last()->data);
    }

    public function test_projects_roll_back(): void
    {
        $this->travel(-2)->seconds();

        $project = Project::factory()->create(['name' => 'Old Name']);

        $this->travelBack();

        $project->name = 'New Name';
        $project->save();

        $project->rollBackToTime(now()->subSecond());

        $this->assertEquals('Old Name', $project->name);
    }

    public function test_rollback_stops_at_the_first_retained_project_revision(): void
    {
        $this->travelTo('2026-01-01 10:00:00.123455');
        Project::factory()->create();
        $project = Project::factory()->create(['name' => 'Original']);
        $feature = Feature::factory()->for($project)->create();
        $project->revisions()->delete();
        $before = now();

        $this->travelTo($before->copy()->addMicrosecond());
        $feature->update(['name' => 'First retained change']);
        $checkpoint = now();
        $this->travel(1)->second();
        $project->update(['name' => 'Later']);

        $project->rollBackToTime($checkpoint);
        $this->assertSame('Original', $project->name);

        $this->expectException(LogicException::class);
        $feature->rollBackToTime($before);
    }

    public function test_rollback_fails_when_all_project_revisions_have_been_purged(): void
    {
        $project = Project::factory()->create();
        $project->revisions()->delete();

        $this->expectException(LogicException::class);
        $project->rollBackToTime(now());
    }

    public function test_projects_cannot_roll_back_before_they_were_made(): void
    {
        $this->expectException(LogicException::class);

        $this->travel(-1)->seconds();

        $project = Project::factory()->create(['name' => 'Old Name']);

        $this->travelBack();

        $project->rollBackToTime(now()->subSeconds(2));
    }

    public function test_features_can_be_rolled_back(): void
    {
        $this->travel(-2)->seconds();

        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create(['name' => 'Old Name']);

        $this->travelBack();

        $feature->name = 'New Name';
        $feature->save();

        $project->rollBackToTime(now()->subSecond(), ['features']);

        $this->assertEquals('Old Name', $project->features->first()->name);
    }

    public function test_features_can_be_rolled_back_after_soft_deleting()
    {
        $this->travel(-2)->seconds();

        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();

        $this->travelBack();

        $feature->delete();

        $project->rollBackToTime(now()->subSecond(), ['features']);

        $this->assertFalse($project->features->first()->trashed());
    }

    public function test_deleted_features_are_not_revived_after_roll_back(): void
    {
        $this->travel(-2)->seconds();

        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();

        $feature->delete();

        $this->travelBack();

        $project->rollBackToTime(now()->subSecond(), ['features']);

        $this->assertTrue($project->features->isEmpty());
    }

    public function test_features_made_after_the_timestamp_are_not_included(): void
    {
        $this->travelTo(now()->subSeconds(2));

        $project = Project::factory()->create();

        $this->travelBack();

        $feature = Feature::factory()->for($project)->create();

        $project->rollBackToTime(now()->subSecond(1), ['features']);

        $this->assertTrue($project->features->isEmpty());
    }

    public function test_relations_added_after_the_timestamp_are_not_included_after_roll_back(): void
    {
        $this->travelTo(now()->subSeconds(2));

        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();

        $this->travelBack();

        Requirement::factory()->for($feature)->create();

        $project->rollBackToTime(now()->subSecond(1), ['features.requirements']);

        $this->assertTrue($project->features->first()->requirements->isEmpty());
    }

    public function test_has_many_through_rolls_back(): void
    {
        $this->travelTo(now()->subSeconds(2));

        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();
        $requirement = Requirement::factory()->for($feature)->create();

        $this->travelBack();

        $feature->delete();

        $project->rollBackToTime(now()->subSecond(1), ['requirements']);

        $this->assertTrue($project->requirements->isNotEmpty());
    }

    public function test_eager_loading_rolls_back(): void
    {
        $this->travelTo(now()->subSeconds(2));

        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();
        $requirement = Requirement::factory()->for($feature)->create(['name' => 'Old Name']);

        $this->travelBack();

        $requirement->name = 'New Name';
        $requirement->save();

        $project->rollBackToTime(now()->subSecond(), ['features.requirements']);

        $this->assertEquals('Old Name', $project->features->first()->requirements->first()->name);
    }
}
