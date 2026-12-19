<?php

namespace Tests\Feature;

use App\Actions\Projects\PublishProject;
use App\Actions\Projects\UnpublishProject;
use App\Enums\Role;
use App\Events\ProjectItemSaved;
use App\Models\Account;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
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
        PublishProject::run($project, 'shared-project');
        $this->get('/specifications/shared-project')->assertOk()
            ->assertSee('Shared specification')->assertSee('A feature')->assertSee('do something')
            ->assertSee('href="#requirement_' . $requirement->sqid . '"', false)->assertSeeText('Do something');
        UnpublishProject::run($project);
        $this->get('/specifications/shared-project')->assertNotFound();
        $this->get('/specifications/invalid')->assertNotFound();
    }

    public function test_signed_in_non_collaborator_can_view_the_public_preview(): void
    {
        $project = Project::factory()->published('shared-project')->create(['name' => 'Public specification']);
        $this->actingAs(Account::factory()->create());

        $this->get('/specifications/shared-project')->assertOk()->assertSee('Public specification');
        UnpublishProject::run($project);
        $this->get('/specifications/shared-project')->assertNotFound();
    }

    public function test_signed_in_non_collaborator_can_read_and_export_only_public_specifications(): void
    {
        $project = Project::factory()->published('shared-project')->create(['name' => 'Shared project']);
        $feature = Feature::factory()->for($project)->create(['name' => 'Shared feature']);
        $requirement = Requirement::factory()->for($feature)->create();
        $this->actingAsAccount();

        $this->getJson('/api/projects/' . $project->sqid . '?hydrate=true')
            ->assertOk()->assertJsonPath('data.name', 'Shared project')
            ->assertJsonPath('data.features.0.name', 'Shared feature')
            ->assertJsonCount(0, 'data.participants');
        $this->get('/exports/' . $project->sqid . '/json')->assertOk()->assertSee('Shared feature');
        $this->getJson('/api/requirements/' . $requirement->sqid)->assertOk();
        $this->getJson('/api/participants?project_id=' . $project->sqid)->assertUnprocessable();
        $this->postJson('/api/projects/' . $project->sqid . '/edit', ['name' => 'Changed'])->assertForbidden();
        $this->postJson('/api/projects/' . $project->sqid . '/unpublish')->assertForbidden();
        $this->getJson('/api/projects/' . $project->sqid . '/changes?since=' . now()->subDay()->toISOString())->assertForbidden();

        UnpublishProject::run($project);
        $this->getJson('/api/projects/' . $project->sqid . '?hydrate=true')->assertNotFound();
        $this->get('/exports/' . $project->sqid . '/json')->assertNotFound();
    }

    public function test_following_a_public_project_tracks_changes_without_granting_team_access(): void
    {
        $fixture = $this->createProjectFixture();
        $project = $fixture['project'];
        $url = '/api/projects/' . $project->sqid;
        $follower = $this->actingAsAccount();
        $this->postJson($url . '/follow')->assertNotFound();

        PublishProject::run($project, 'shared');
        $this->getJson($url . '?hydrate=1')->assertOk();
        $this->getJson('/api/projects')->assertJsonCount(0, 'data');
        $this->postJson($url . '/follow', ['role' => 'owner'])->assertOk()
            ->assertJsonCount(1, 'data.participants')
            ->assertJsonPath('data.participants.0.role', 'follower');
        $this->postJson($url . '/follow')->assertOk();
        $this->getJson('/api/projects')->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.collaborators_count')
            ->assertJsonPath('data.0.read_at', $project->fresh()->activity_at->toJSON());

        $this->travel(1)->minute();
        $this->actingAsAccount($fixture['account']);
        $fixture['criterion']->update(['name' => 'New change']);
        $activity = $project->fresh()->activity_at->toJSON();
        $this->actingAsAccount($follower);
        $this->assertTrue($follower->participants()->sole()->read_at->isBefore($activity));
        $this->postJson($url . '/read', ['activity_at' => $activity])->assertNoContent();
        $this->assertTrue($follower->participants()->sole()->updated_at->isBefore($activity));
        $this->getJson($url . '?hydrate=1')->assertOk()->assertJsonPath('data.read_at', $activity);
        $this->getJson($url . '/changes?since=' . now()->subDay()->toISOString())->assertForbidden();
        $this->getJson('/api/participants?project_id=' . $project->sqid)->assertUnprocessable();
        $this->postJson($url . '/edit', ['name' => 'Changed'])->assertForbidden();
        $this->assertFalse($follower->can('collaborate', $fixture['requirement']));

        $this->actingAsAccount($fixture['account']);
        $this->getJson('/api/participants?project_id=' . $project->sqid)->assertJsonCount(1, 'data');
        $this->assertFalse($project->collaborators()->whereKey($follower)->exists());
        $this->postJson($url . '/follow')->assertForbidden();
        $this->postJson($url . '/unfollow')->assertNoContent();
        $this->assertTrue($fixture['account']->owns($project));

        $this->actingAsAccount($follower);
        $this->postJson($url . '/unfollow')->assertNoContent();
        $this->getJson('/api/projects')->assertJsonCount(0, 'data');
        $this->getJson($url . '?hydrate=1')->assertOk()->assertJsonCount(0, 'data.participants');
    }

    public function test_archiving_blocks_new_follows_and_still_allows_unfollowing(): void
    {
        $project = Project::factory()->archived()->published('archived')->create();
        $account = $this->actingAsAccount();
        $url = '/api/projects/' . $project->sqid;
        $this->postJson($url . '/follow')->assertForbidden();
        $follow = $this->attachParticipant($account, $project, Role::FOLLOWER);
        $this->postJson($url . '/unfollow')->assertNoContent();
        $this->assertModelMissing($follow);
    }

    public function test_unpublishing_hides_followed_projects_until_they_are_published_again(): void
    {
        $fixture = $this->createProjectFixture();
        $project = $fixture['project'];
        PublishProject::run($project, 'shared');
        $url = '/api/projects/' . $project->sqid;
        $follower = $this->actingAsAccount();
        $id = $this->postJson($url . '/follow')->assertOk()->json('data.participants.0.id');

        $this->actingAsAccount($fixture['account']);
        $this->postJson($url . '/unpublish')->assertOk()->assertJsonMissingPath('data.participants');
        $this->actingAsAccount($follower);
        $this->getJson('/api/projects')->assertJsonCount(0, 'data');
        $this->getJson($url . '?hydrate=1')->assertNotFound();
        $this->getJson('/api/requirements/' . $fixture['requirement']->sqid)->assertNotFound();
        $this->get('/exports/' . $project->sqid . '/json')->assertNotFound();
        $this->postJson($url . '/read', ['activity_at' => now()->toJSON()])->assertNotFound();

        $this->actingAsAccount($fixture['account']);
        $this->postJson($url . '/publish', ['slug' => 'republished'])->assertOk();
        $this->actingAsAccount($follower);
        $this->getJson('/api/projects')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.participants.0.id', $id);
    }

    public function test_an_invitation_promotes_a_follower_in_place_and_preserves_their_read_position(): void
    {
        Notification::fake();
        $fixture = $this->createProjectFixture();
        $project = $fixture['project'];
        PublishProject::run($project, 'shared');
        $follower = $this->actingAsAccount();
        $this->postJson('/api/projects/' . $project->sqid . '/follow')->assertOk();
        $follow = $follower->participants()->sole();

        $this->actingAsAccount($fixture['account']);
        $input = ['email' => $follower->email, 'project_id' => $project->sqid];
        $this->postJson('/api/invitations', $input + ['role' => 'follower'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson('/api/participants/' . $follow->sqid . '/edit', ['role' => 'editor'])->assertNotFound();
        $invitation = $this->postJson('/api/invitations', $input + ['role' => 'editor'])->assertSuccessful()->json('data.id');
        $this->actingAsAccount($follower);
        $this->postJson('/api/invitations/' . $invitation . '/accept')->assertNoContent();
        $this->assertTrue($follow->is($follower->participants()->sole()));
        $this->assertSame(Role::EDITOR, $follow->fresh()->role);
        $this->assertTrue($follow->read_at->equalTo($follow->fresh()->read_at));
        UnpublishProject::run($project);
        $this->getJson('/api/projects')->assertJsonCount(1, 'data');
        $this->assertTrue($follower->canEdit($project));
    }

    public function test_only_an_active_owner_can_change_publishing(): void
    {
        $owner = Account::factory()->create();
        $editor = Account::factory()->create();
        $project = Project::factory()->create();
        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->attachParticipant($editor, $project, Role::EDITOR);

        $this->actingAsAccount($editor);
        $this->postJson('/api/projects/' . $project->sqid . '/publish', ['slug' => 'shared-project'])->assertForbidden();
        $this->postJson('/api/projects/' . $project->sqid . '/unpublish')->assertForbidden();
        $this->assertNull($project->fresh()->slug);

        $this->actingAsAccount($owner);
        $this->postJson('/api/projects/' . $project->sqid . '/publish', ['slug' => 'Invalid slug'])->assertUnprocessable();
        $this->postJson('/api/projects/' . $project->sqid . '/publish', ['slug' => 'shared-project'])
            ->assertOk()->assertJsonPath('data.slug', 'shared-project')->assertJsonMissingPath('data.is_public');
        $this->assertSame('shared-project', $project->fresh()->slug->name);
        $project->forceFill(['archived_at' => now()])->save();
        $this->postJson('/api/projects/' . $project->sqid . '/unpublish')->assertForbidden();
    }

    public function test_publishing_requires_a_unique_valid_slug_and_allows_changing_it(): void
    {
        $owner = $this->actingAsAccount();
        $project = Project::factory()->create();
        $this->attachParticipant($owner, $project, Role::OWNER);
        $other = Project::factory()->published('taken')->create();
        $url = '/api/projects/' . $project->sqid . '/publish';

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => null])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => 'taken'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => 'Bad slug'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson($url, ['slug' => 'my-project'])->assertOk()->assertJsonPath('data.slug', 'my-project');
        $this->get('/specifications/my-project')->assertOk();
        $this->postJson($url, ['slug' => 'my-project'])->assertOk();
        $this->postJson($url, ['slug' => 'new-name'])->assertOk()->assertJsonPath('data.slug', 'new-name');
        $this->assertSame('new-name', $project->fresh()->slug->name);
        $this->get('/specifications/my-project')->assertNotFound();
        $this->get('/specifications/new-name')->assertOk();
        $this->postJson('/api/projects/' . $project->sqid . '/unpublish')
            ->assertOk()->assertJsonPath('data.slug', null)->assertJsonMissingPath('data.is_public');
        $this->get('/specifications/new-name')->assertNotFound();

        $other->forceDelete();
        $this->postJson($url, ['slug' => 'taken'])->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    public function test_only_actual_slug_changes_are_broadcast_even_in_the_same_second(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create();
        Event::fake([ProjectItemSaved::class]);

        PublishProject::run($project, 'public');
        PublishProject::run($project, 'public');
        PublishProject::run($project, 'renamed');
        UnpublishProject::run($project);
        UnpublishProject::run($project);

        $events = Event::dispatched(ProjectItemSaved::class);
        $this->assertSame(['public', 'renamed', null], $events->map(fn($event) => $event[0]->broadcastWith()['data']['slug'])->all());
    }

    public function test_slug_changes_keep_publication_time_without_creating_project_revisions(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create();
        $this->travel(1)->minute();
        PublishProject::run($project, 'first-name');
        $published_at = now();
        $this->travel(1)->minute();
        PublishProject::run($project, 'new-name');

        $this->assertDatabaseCount('slugs', 1);
        $this->assertTrue($project->slug->created_at->equalTo($published_at));
        $this->assertTrue($project->slug->updated_at->equalTo(now()));
        $this->assertEmpty($project->fresh()->getHistory());

        UnpublishProject::run($project);
        $this->assertEmpty($project->fresh()->getHistory());
        $this->assertDatabaseCount('slugs', 0);
        $this->assertNull($project->slug);
    }

    public function test_rich_text_is_sanitized_and_rendered_in_the_initial_response(): void
    {
        $project = Project::factory()->published('shared-project')->create([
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
