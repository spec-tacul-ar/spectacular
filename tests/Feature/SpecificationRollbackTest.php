<?php

namespace Tests\Feature;

use App\Models\Actor;
use App\Models\Criterion;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SpecificationRollbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-01 10:00:00');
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

        $project->rollBack($at, ['actors']);

        $this->assertSame($original_order, $project->actors->modelKeys());
    }

    public function test_rollback_restores_feature_order(): void
    {
        $project = Project::factory()->create();
        $first = Feature::factory()->for($project)->create(['weight' => 1]);
        $second = Feature::factory()->for($project)->create(['weight' => 2]);
        $at = $this->checkpoint();
        $second->update(['weight' => 0]);

        $project->rollBack($at, ['features']);

        $this->assertSame([$first->id, $second->id], $project->features->modelKeys());
    }

    public function test_rollback_restores_requirement_order(): void
    {
        $feature = Feature::factory()->for(Project::factory())->create();
        $first = Requirement::factory()->for($feature)->create(['weight' => 1]);
        $second = Requirement::factory()->for($feature)->create(['weight' => 2]);
        $at = $this->checkpoint();
        $second->update(['weight' => 0]);

        $feature->rollBack($at, ['requirements']);

        $this->assertSame([$first->id, $second->id], $feature->requirements->modelKeys());
    }

    public function test_rollback_restores_criterion_order(): void
    {
        $requirement = $this->createRequirement();
        $first = Criterion::factory()->for($requirement)->create(['weight' => 1]);
        $second = Criterion::factory()->for($requirement)->create(['weight' => 2]);
        $at = $this->checkpoint();
        $second->update(['weight' => 0]);

        $requirement->rollBack($at, ['criteria']);

        $this->assertSame([$first->id, $second->id], $requirement->criteria->modelKeys());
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
