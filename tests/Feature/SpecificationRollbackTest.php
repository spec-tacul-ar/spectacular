<?php

namespace Tests\Feature;

use App\Actions\Requirements\AppendToRequirement;
use App\Models\Actor;
use App\Models\Criterion;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\Unknown;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

class SpecificationRollbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-01 10:00:00');
    }

    public function test_revision_rollback_includes_the_selected_edit_and_excludes_later_changes_in_the_same_second(): void
    {
        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create(['name' => 'Original']);
        $this->travelTo('2026-01-01 10:00:00.123456');
        $feature->update(['name' => 'Selected']);
        $revision = $feature->history()->whereNotNull('data')->sole();

        $feature->update(['name' => 'Later']);
        Requirement::factory()->for($feature)->create();
        $feature->delete();
        Feature::factory()->for($project)->create();

        $project->rollBackToRevision($revision->id, ['features.requirements']);

        $restored = $project->features->sole();
        $this->assertSame($feature->id, $restored->id);
        $this->assertSame('Selected', $restored->name);
        $this->assertEmpty($restored->requirements);
    }

    public function test_revision_rollback_uses_a_feature_checkpoint_when_the_project_has_no_history(): void
    {
        $project = Project::factory()->create();
        $project->history()->delete();
        $feature = Feature::factory()->for($project)->create(['name' => 'Original']);
        $checkpoint = $feature->history()->sole();
        $feature->update(['name' => 'Edited']);

        $project->rollBackToRevision($checkpoint->id, ['features']);

        $this->assertSame('Original', $project->features->sole()->name);
    }

    public function test_revision_rollback_rejects_a_checkpoint_from_another_project(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();

        $this->expectException(ModelNotFoundException::class);
        $project->rollBackToRevision($other->history()->sole()->id);
    }

    public function test_revision_rollback_rejects_a_checkpoint_before_the_item_was_created_in_the_same_second(): void
    {
        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();

        $this->expectException(LogicException::class);
        $feature->rollBackToRevision($project->history()->sole()->id);
    }

    public function test_rollback_matches_live_order_for_empty_zero_and_tied_actor_weights(): void
    {
        $project = Project::factory()->create();
        $first = Actor::factory()->for($project)->create(['weight' => 0]);
        $empty = Actor::factory()->for($project)->create(['weight' => null]);
        Actor::factory()->for($project)->create(['weight' => 0]);
        $original_order = $project->actors->modelKeys();
        $at = $this->checkpoint();
        $first->update(['weight' => 1]);
        $empty->update(['weight' => 2]);

        $project->rollBackToTime($at, ['actors']);

        $this->assertSame($original_order, $project->actors->modelKeys());
    }

    public function test_rollback_restores_feature_order(): void
    {
        $project = Project::factory()->create();
        $first = Feature::factory()->for($project)->create(['weight' => 1]);
        $second = Feature::factory()->for($project)->create(['weight' => 2]);
        $at = $this->checkpoint();
        $second->update(['weight' => 0]);

        $project->rollBackToTime($at, ['features']);

        $this->assertSame([$first->id, $second->id], $project->features->modelKeys());
    }

    public function test_rollback_restores_requirement_order(): void
    {
        $feature = Feature::factory()->for(Project::factory())->create();
        $first = Requirement::factory()->for($feature)->create(['weight' => 1]);
        $second = Requirement::factory()->for($feature)->create(['weight' => 2]);
        $at = $this->checkpoint();
        $second->update(['weight' => 0]);

        $feature->rollBackToTime($at, ['requirements']);

        $this->assertSame([$first->id, $second->id], $feature->requirements->modelKeys());
    }

    public function test_rollback_restores_criterion_order(): void
    {
        $requirement = $this->createRequirement();
        $first = Criterion::factory()->for($requirement)->create(['weight' => 1]);
        $second = Criterion::factory()->for($requirement)->create(['weight' => 2]);
        $at = $this->checkpoint();
        $second->update(['weight' => 0]);

        $requirement->rollBackToTime($at, ['criteria']);

        $this->assertSame([$first->id, $second->id], $requirement->criteria->modelKeys());
    }

    public function test_rollback_restores_a_requirement_moved_between_existing_features(): void
    {
        $requirement = $this->createRequirement();
        $original = $requirement->feature;
        $project = $original->project;
        $destination = Feature::factory()->for($project)->create();
        $at = $this->checkpoint();
        $requirement->update(['feature_id' => $destination->id]);

        $project->rollBackToTime($at, ['features', 'features.requirements']);

        $this->assertSame([$requirement->id], $project->features->findOrFail($original->id)->requirements->modelKeys());
        $this->assertTrue($project->features->findOrFail($destination->id)->requirements->isEmpty());
    }

    public function test_rollback_restores_a_requirement_moved_to_a_newer_feature(): void
    {
        $requirement = $this->createRequirement();
        $original = $requirement->feature;
        $project = $original->project;
        $at = $this->checkpoint();
        $destination = Feature::factory()->for($project)->create();
        $requirement->update(['feature_id' => $destination->id]);

        $project->rollBackToTime($at, ['features', 'features.requirements']);

        $this->assertSame([$original->id], $project->features->modelKeys());
        $this->assertSame([$requirement->id], $project->features->sole()->requirements->modelKeys());
    }

    public function test_revision_rollback_resolves_a_soft_deleted_project(): void
    {
        $requirement = $this->createRequirement();
        $checkpoint = $requirement->history()->sole();
        $requirement->update(['name' => 'edit articles']);
        $requirement->feature->project->delete();
        $requirement = $requirement->fresh();

        $requirement->rollBackToRevision($checkpoint->id);

        $this->assertSame('publish articles', $requirement->name);
    }

    public function test_revision_rollback_resolves_the_project_through_soft_deleted_parents(): void
    {
        $requirement = $this->createRequirement();
        $project = $requirement->feature->project;
        $actor = Actor::factory()->for($project)->create();
        $assignment = $requirement->assignments()->create(['actor_id' => $actor->id]);
        $criterion = Criterion::factory()->for($requirement)->create();
        $unknown = Unknown::factory()->for($requirement)->create();
        $revision_id = $project->revisions()->max('id');

        $requirement->feature->delete();

        foreach ([$requirement, $assignment, $criterion, $unknown] as $item) {
            $item->refresh();
            $this->assertTrue($item->trashed());
            $this->assertTrue($item->project->is($project));
            $item->rollBackToRevision($revision_id);
            $this->assertFalse($item->trashed());
        }
    }

    public function test_nested_rollback_restores_implicit_parents_and_sibling_collections(): void
    {
        $requirement = $this->createRequirement();
        $feature = $requirement->feature;
        $project = $feature->project;
        $criterion = Criterion::factory()->for($requirement)->create();
        $unknown = Unknown::factory()->for($requirement)->create();
        $at = $this->checkpoint();
        $feature->delete();

        $project->rollBackToTime($at, ['features.requirements.criteria', 'features.requirements.unknowns']);

        $restored = $project->features->sole()->requirements->sole();
        $this->assertSame($requirement->id, $restored->id);
        $this->assertSame([$criterion->id], $restored->criteria->modelKeys());
        $this->assertSame([$unknown->id], $restored->unknowns->modelKeys());
    }

    public function test_rollback_uses_the_original_actor_name_in_the_story_title(): void
    {
        $requirement = $this->createRequirement();
        $actor = Actor::factory()->for($requirement->feature->project)->create(['name' => 'Editors']);
        $requirement->assignments()->create(['actor_id' => $actor->id]);
        $at = $this->checkpoint();
        $actor->update(['name' => 'Authors']);

        $requirement->rollBackToTime($at, ['assignments.actor']);

        $this->assertSame('Editors can publish articles', $requirement->title);
    }

    public function test_rollback_uses_the_assignments_and_actor_names_at_the_checkpoint(): void
    {
        $requirement = $this->createRequirement();
        $project = $requirement->feature->project;
        $editors = Actor::factory()->for($project)->create(['name' => 'Editors']);
        $authors = Actor::factory()->for($project)->create(['name' => 'Authors']);
        $assignment = $requirement->assignments()->create(['actor_id' => $editors->id]);
        $at = $this->checkpoint();

        $assignment->delete();
        $editors->update(['name' => 'Reviewers']);
        $requirement->assignments()->create(['actor_id' => $authors->id]);

        $requirement->rollBackToTime($at, ['assignments.actor']);

        $this->assertSame([$assignment->id], $requirement->assignments->modelKeys());
        $this->assertSame($editors->id, $requirement->assignments->sole()->actor->id);
        $this->assertSame('Editors can publish articles', $requirement->title);
        $this->assertSame('Authors can publish articles', $requirement->fresh()->title);
    }

    public function test_project_rollback_excludes_a_reassignment_after_the_selected_revision(): void
    {
        $requirement = $this->createRequirement();
        $project = $requirement->feature->project;
        $actor = Actor::factory()->for($project)->create(['name' => 'Editors']);
        $assignment = $requirement->assignments()->create(['actor_id' => $actor->id]);
        $assignment->delete();
        $checkpoint = $assignment->history()->get()->last();
        $requirement->assignments()->create(['actor_id' => $actor->id]);

        $project->rollBackToRevision($checkpoint->id, ['actors', 'features.requirements.assignments.actor']);

        $this->assertSame([$actor->id], $project->actors->modelKeys());
        $this->assertSame('Users can publish articles', $project->features->sole()->requirements->sole()->title);
    }

    public function test_project_rollback_restores_shared_actors_in_their_original_order(): void
    {
        $first = $this->createRequirement();
        $second = Requirement::factory()->for($first->feature)->create(['name' => 'review articles']);
        $project = $first->feature->project;
        $editors = Actor::factory()->for($project)->create(['name' => 'Editors', 'weight' => 2]);
        $authors = Actor::factory()->for($project)->create(['name' => 'Authors', 'weight' => 1]);
        $first->assignments()->create(['actor_id' => $editors->id]);
        $first->assignments()->create(['actor_id' => $authors->id]);
        $second->assignments()->create(['actor_id' => $authors->id]);
        $at = $this->checkpoint();

        $editors->update(['weight' => 0]);
        $authors->delete();

        $project->rollBackToTime($at, ['features.requirements.assignments.actor']);

        $requirements = $project->features->sole()->requirements;
        $this->assertSame('Authors and Editors can publish articles', $requirements->find($first->id)->title);
        $this->assertSame('Authors can review articles', $requirements->find($second->id)->title);
    }

    public function test_rollback_restores_a_deleted_actor_and_its_assignment(): void
    {
        $requirement = $this->createRequirement();
        $project = $requirement->feature->project;
        $actor = Actor::factory()->for($project)->create();
        $assignment = $requirement->assignments()->create(['actor_id' => $actor->id]);
        $at = $this->checkpoint();
        $actor->delete();

        $project->rollBackToTime($at, ['actors', 'actors.assignments']);

        $this->assertSame([$actor->id], $project->actors->modelKeys());
        $this->assertSame([$assignment->id], $project->actors->sole()->assignments->modelKeys());
    }

    public function test_rollback_restores_an_unknown_and_the_description_before_resolution(): void
    {
        $requirement = $this->createRequirement();
        $description = $requirement->description;
        $unknown = Unknown::factory()->for($requirement)->create();
        $at = $this->checkpoint();
        $unknown->delete();
        AppendToRequirement::run($requirement, ['text' => 'Only editors may publish.']);

        $requirement->refresh()->rollBackToTime($at, ['unknowns']);

        $this->assertSame([$unknown->id], $requirement->unknowns->modelKeys());
        $this->assertSame($description, $requirement->description);
    }

    public function test_rollback_restores_completion_before_a_criterion_edit(): void
    {
        $requirement = $this->createRequirement();
        $criterion = Criterion::factory()->for($requirement)->create(['is_complete' => true]);
        $this->travel(1)->minute();
        $requirement->refresh()->markVerified();
        $this->assertTrue($requirement->is_verified);
        $at = $this->checkpoint();
        $criterion->update(['name' => 'Articles must have a title']);
        $this->assertFalse($requirement->refresh()->is_verified);

        $requirement->rollBackToTime($at, ['criteria']);

        $this->assertTrue($requirement->is_verified);
    }

    public function test_rollback_uses_the_original_project_locale_in_story_titles(): void
    {
        $requirement = $this->createRequirement();
        $project = $requirement->feature->project;
        $at = $this->checkpoint();
        $project->update(['locale' => 'de']);
        $this->assertSame('Benutzer können publish articles', $requirement->fresh()->title);

        $project->rollBackToTime($at, ['features', 'features.requirements']);

        $this->assertSame('Users can publish articles', $project->features->sole()->requirements->sole()->title);
    }

    public function test_rollback_includes_a_child_at_its_exact_creation_time(): void
    {
        $project = Project::factory()->create();
        $this->travel(1)->minute();
        $feature = Feature::factory()->for($project)->create();

        $project->rollBackToTime($feature->created_at, ['features']);

        $this->assertSame([$feature->id], $project->features->modelKeys());
    }

    private function createRequirement(): Requirement
    {
        $project = Project::factory()->create(['locale' => 'en']);
        $feature = Feature::factory()->for($project)->create();

        return Requirement::factory()->for($feature)->create([
            'blocked_reason' => null,
            'name' => 'publish articles',
        ]);
    }

    private function checkpoint(): Carbon
    {
        $this->travel(1)->minute();
        $at = now();
        $this->travel(1)->minute();

        return $at;
    }
}
