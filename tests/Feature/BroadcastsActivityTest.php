<?php

namespace Tests\Feature;

use App\Actions\Requirements\EditRequirement;
use App\Events\ProjectItemSaved;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class BroadcastsActivityTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_assignment_changes_read_the_requirement_once_and_broadcast_its_current_state(): void
    {
        $fixture = $this->createProjectFixture();
        $requirement = $fixture['requirement'];
        $assignment = $requirement->assignments->sole();
        $this->assertSame($requirement, $assignment->requirement);
        $this->assertSame($requirement, $fixture['assignment']->requirement);

        // Another instance verifies the requirement after the assignment was loaded.
        $requirement->fresh()->markVerified();
        $this->assertFalse($requirement->is_verified);
        Event::fake([ProjectItemSaved::class]);

        DB::enableQueryLog();
        $assignment->delete();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $table = DB::connection()->getQueryGrammar()->wrapTable('requirements');
        $reads = collect($queries)->pluck('query')->filter(fn($sql) => str_contains($sql, "from $table "));
        $this->assertCount(1, $reads);
        $payload = $this->payloads('requirements')->sole();
        $this->assertFalse($payload['is_verified']);
        $this->assertArrayNotHasKey('activity_at', $payload);
        $this->assertTrue($requirement->fresh()->updated_at->equalTo($payload['updated_at']));
    }

    public function test_editing_a_child_of_an_unverified_requirement_does_not_broadcast_the_requirement(): void
    {
        $fixture = $this->createProjectFixture();
        Event::fake([ProjectItemSaved::class]);

        $fixture['criterion']->update(['name' => 'Edited']);

        $this->assertSame(['Edited'], $this->payloads('criteria')->pluck('name')->all());
        $this->assertCount(0, $this->payloads('requirements'));
    }

    public function test_resubmitting_an_unchanged_requirement_and_its_children_broadcasts_nothing(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        Event::fake([ProjectItemSaved::class]);

        EditRequirement::run($fixture['requirement'], [
            'criteria' => [$fixture['criterion']->only('id', 'name')],
            'unknowns' => [$fixture['unknown']->only('id', 'name')],
        ]);

        Event::assertNotDispatched(ProjectItemSaved::class);
    }

    public function test_a_second_save_does_not_repeat_an_earlier_edit_on_the_same_instance(): void
    {
        $fixture = $this->createProjectFixture();
        $criterion = $fixture['criterion'];
        $criterion->update(['name' => 'Edited']);
        Event::fake([ProjectItemSaved::class]);

        $criterion->save();

        Event::assertNotDispatched(ProjectItemSaved::class);
    }

    public function test_a_project_edit_broadcasts_once_when_activity_advances(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create();
        Event::fake([ProjectItemSaved::class]);

        $this->travel(1)->second();
        $project->update(['name' => 'Edited']);

        $this->assertSame(['Edited'], $this->payloads('projects')->pluck('name')->all());
    }

    public function test_feature_edits_broadcast_once_even_when_activity_stays_in_the_same_second(): void
    {
        $this->freezeSecond();
        $feature = Feature::factory()->for(Project::factory())->create();
        Event::fake([ProjectItemSaved::class]);

        $this->travel(1)->second();
        $feature->update(['name' => 'First']);
        $feature->update(['name' => 'Second']);
        $feature->save();

        $this->assertSame(['First', 'Second'], $this->payloads('features')->pluck('name')->all());
        $this->assertCount(1, $this->payloads('projects'));
    }

    public function test_a_new_requirement_broadcasts_once_with_its_reference(): void
    {
        $feature = Feature::factory()->for(Project::factory())->create();
        Event::fake([ProjectItemSaved::class]);

        $requirement = Requirement::factory()->for($feature)->create();

        $this->assertSame([$requirement->reference], $this->payloads('requirements')->pluck('reference')->all());
    }

    private function payloads(string $repository): Collection
    {
        return Event::dispatched(ProjectItemSaved::class)
            ->map(fn($event) => $event[0]->broadcastWith())
            ->where('repository', $repository)
            ->pluck('data');
    }
}
