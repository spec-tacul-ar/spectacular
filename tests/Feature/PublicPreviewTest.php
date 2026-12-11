<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class PublicPreviewTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_guest_can_only_view_a_public_project_and_access_is_revoked(): void
    {
        $project = Project::factory()->create(['name' => 'Shared specification']);
        $feature = Feature::factory()->for($project)->create(['name' => 'A feature']);
        $requirement = Requirement::factory()->for($feature)->create(['name' => 'do something']);

        $this->get('/specifications/shared-project')->assertNotFound();
        $project->update(['slug' => 'shared-project']);
        $this->get('/specifications/shared-project')->assertOk()
            ->assertSee('Shared specification')->assertSee('A feature')->assertSee('do something')
            ->assertSee('href="#requirement_' . $requirement->sqid . '"', false)->assertSeeText('Do something');
        $project->update(['slug' => null]);
        $this->get('/specifications/shared-project')->assertNotFound();
        $this->get('/specifications/invalid')->assertNotFound();
    }

    public function test_signed_in_non_collaborator_can_view_the_public_preview(): void
    {
        $project = Project::factory()->create(['slug' => 'shared-project', 'name' => 'Public specification']);
        $this->actingAs(Account::factory()->create());

        $this->get('/specifications/shared-project')->assertOk()->assertSee('Public specification');
        $project->update(['slug' => null]);
        $this->get('/specifications/shared-project')->assertNotFound();
    }

    public function test_signed_in_non_collaborator_can_read_and_export_only_public_specifications(): void
    {
        $project = Project::factory()->create(['slug' => 'shared-project', 'name' => 'Shared project']);
        $feature = Feature::factory()->for($project)->create(['name' => 'Shared feature']);
        $requirement = Requirement::factory()->for($feature)->create();
        $this->actingAsAccount();

        $this->getJson('/api/projects/' . $project->sqid . '?hydrate=true')
            ->assertOk()->assertJsonPath('data.name', 'Shared project')
            ->assertJsonPath('data.features.0.name', 'Shared feature')
            ->assertJsonCount(0, 'data.collaborations');
        $this->get('/exports/' . $project->sqid . '/json')->assertOk()->assertSee('Shared feature');
        $this->getJson('/api/requirements/' . $requirement->sqid)->assertOk();
        $this->getJson('/api/collaborations?project_id=' . $project->sqid)->assertUnprocessable();
        $this->postJson('/api/projects/' . $project->sqid . '/edit', ['name' => 'Changed'])->assertForbidden();
        $this->postJson('/api/projects/' . $project->sqid . '/unpublish')->assertForbidden();
        $this->getJson('/api/projects/' . $project->sqid . '/changes?since=' . now()->subDay()->toISOString())->assertForbidden();

        $project->update(['slug' => null]);
        $this->getJson('/api/projects/' . $project->sqid . '?hydrate=true')->assertNotFound();
        $this->get('/exports/' . $project->sqid . '/json')->assertNotFound();
    }

    public function test_only_an_active_owner_can_change_publishing(): void
    {
        $owner = Account::factory()->create();
        $editor = Account::factory()->create();
        $project = Project::factory()->create();
        $this->attachCollaboration($owner, $project, Role::OWNER);
        $this->attachCollaboration($editor, $project, Role::EDITOR);

        $this->actingAsAccount($editor);
        $this->postJson('/api/projects/' . $project->sqid . '/publish', ['slug' => 'shared-project'])->assertForbidden();
        $this->postJson('/api/projects/' . $project->sqid . '/unpublish')->assertForbidden();
        $this->assertNull($project->fresh()->slug);

        $this->actingAsAccount($owner);
        $this->postJson('/api/projects/' . $project->sqid . '/publish', ['slug' => 'Invalid slug'])->assertUnprocessable();
        $this->postJson('/api/projects/' . $project->sqid . '/publish', ['slug' => 'shared-project'])
            ->assertOk()->assertJsonPath('data.is_public', true);
        $this->assertSame('shared-project', $project->fresh()->slug);
        $project->forceFill(['archived_at' => now()])->save();
        $this->postJson('/api/projects/' . $project->sqid . '/unpublish')->assertForbidden();
    }

    public function test_publishing_requires_a_unique_valid_slug_and_allows_changing_it(): void
    {
        $owner = $this->actingAsAccount();
        $project = Project::factory()->create();
        $this->attachCollaboration($owner, $project, Role::OWNER);
        $other = Project::factory()->create(['slug' => 'taken']);
        $url = '/api/projects/' . $project->sqid . '/publish';

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => null])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => 'taken'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => 'Bad slug'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => 'my-project'])->assertOk()->assertJsonPath('data.slug', 'my-project');
        $this->get('/specifications/my-project')->assertOk();
        $this->postJson($url, ['slug' => 'my-project'])->assertOk();
        $this->postJson($url, ['slug' => 'new-name'])->assertOk()->assertJsonPath('data.slug', 'new-name');
        $this->assertSame('new-name', $project->fresh()->slug);
        $this->get('/specifications/my-project')->assertNotFound();
        $this->get('/specifications/new-name')->assertOk();
        $this->postJson('/api/projects/' . $project->sqid . '/unpublish')->assertOk()->assertJsonPath('data.is_public', false);
        $this->get('/specifications/new-name')->assertNotFound();

        $other->delete();
        $this->postJson($url, ['slug' => 'taken'])->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    public function test_rich_text_is_sanitized_and_rendered_in_the_initial_response(): void
    {
        $project = Project::factory()->create([
            'slug' => 'shared-project',
            'description' => '<p>Project <strong>context</strong><br>Next line</p><script>alert(1)</script>',
        ]);
        $feature = Feature::factory()->for($project)->create([
            'description' => '<p>Feature <a href="javascript:alert(2)" onclick="alert(3)">link</a></p>',
        ]);
        Requirement::factory()->for($feature)->create([
            'description' => '<p>Requirement <em>details</em></p><img src=x onerror=alert(4)>',
        ]);

        $this->get('/specifications/shared-project')->assertOk()
            ->assertSee('<p>Project <strong>context</strong><br>Next line</p>', false)
            ->assertSee('<p>Requirement <em>details</em></p>', false)
            ->assertSee('Feature')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('javascript:alert', false)
            ->assertDontSee('onclick=', false)
            ->assertDontSee('onerror=', false);
    }
}
