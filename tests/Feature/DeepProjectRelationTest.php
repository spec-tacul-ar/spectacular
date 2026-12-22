<?php

namespace Tests\Feature;

use App\Events\ProjectItemSaved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class DeepProjectRelationTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_indirect_project_items_resolve_and_eager_load_their_project(): void
    {
        $fixture = $this->createProjectFixture();

        foreach (['requirement', 'assignment', 'criterion', 'unknown'] as $item) {
            $model = $fixture[$item]::query()
                ->with('project')
                ->findOrFail($fixture[$item]->id);

            $this->assertTrue($model->relationLoaded('project'));
            $this->assertTrue($model->project->is($fixture['project']));
        }
    }

    public function test_resolving_a_deleted_project_does_not_grant_access_to_its_requirements(): void
    {
        $fixture = $this->createProjectFixture();
        $owner = $fixture['account'];
        $this->assertTrue($owner->can('update', $fixture['requirement']));

        $fixture['project']->delete();
        $requirement = $fixture['requirement']->fresh();

        $this->assertTrue($requirement->project->is($fixture['project']));
        $this->assertFalse($owner->can('view', $requirement));
        $this->assertFalse($owner->can('update', $requirement));
    }

    public function test_saved_events_broadcast_indirect_project_items_to_their_project_channel(): void
    {
        $fixture = $this->createProjectFixture();

        foreach (['requirement', 'assignment', 'criterion', 'unknown'] as $item) {
            $channels = (new ProjectItemSaved($fixture[$item]))->broadcastOn();

            $this->assertSame('private-projects.' . $fixture['project']->sqid, $channels[0]->name);
        }
    }
}
