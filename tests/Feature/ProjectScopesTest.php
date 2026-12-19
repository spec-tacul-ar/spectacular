<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class ProjectScopesTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_is_public_scope_filters_by_slug_presence_in_both_directions(): void
    {
        $published = Project::factory()->published('shared')->create();
        $private = Project::factory()->create();

        $this->assertTrue(Project::query()->isPublic()->sole()->is($published));
        $this->assertTrue(Project::query()->isPublic(false)->sole()->is($private));
    }

    public function test_participants_include_collaborators_and_followers_even_while_a_project_is_private(): void
    {
        $project = Project::factory()->create();
        $accounts = Account::factory()->count(4)->create();
        foreach ([Role::OWNER, Role::EDITOR, Role::VIEWER, Role::FOLLOWER] as $index => $role) {
            $project->addParticipant($accounts[$index], $role);
        }

        $this->assertCount(4, $project->participants);
        $this->assertEqualsCanonicalizing($accounts->take(3)->modelKeys(), $project->collaborators->modelKeys());
        $this->assertTrue($project->followers->sole()->is($accounts->last()));
        $this->assertTrue($accounts->last()->participants->sole()->project->is($project));
        $this->assertTrue($accounts->last()->projects->isEmpty());
    }

    public function test_owned_by_scope_returns_only_projects_owned_by_the_account(): void
    {
        $owner = Account::factory()->create();
        $otherAccount = Account::factory()->create();

        $ownedProject = Project::factory()->create(['name' => 'Owned']);
        $editableProject = Project::factory()->create(['name' => 'Editable']);
        $otherOwnedProject = Project::factory()->create(['name' => 'Other owned']);

        $this->attachParticipant($owner, $ownedProject, Role::OWNER);
        $this->attachParticipant($owner, $editableProject, Role::EDITOR);
        $this->attachParticipant($otherAccount, $otherOwnedProject, Role::OWNER);

        $projects = Project::query()
            ->ownedBy($owner)
            ->pluck('id');

        $this->assertEqualsCanonicalizing([$ownedProject->id], $projects->all());
    }

    public function test_archived_scope_returns_only_archived_projects_by_default(): void
    {
        $archivedProject = Project::factory()->archived()->create();
        Project::factory()->create(['archived_at' => null]);

        $projects = Project::query()
            ->archived()
            ->pluck('id');

        $this->assertEqualsCanonicalizing([$archivedProject->id], $projects->all());
    }

    public function test_archived_scope_can_return_restored_projects(): void
    {
        Project::factory()->archived()->create();
        $restoredProject = Project::factory()->create(['archived_at' => null]);

        $projects = Project::query()
            ->archived(false)
            ->pluck('id');

        $this->assertEqualsCanonicalizing([$restoredProject->id], $projects->all());
    }
}
