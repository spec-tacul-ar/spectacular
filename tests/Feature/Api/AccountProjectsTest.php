<?php

namespace Tests\Feature\Api;

use App\Actions\Projects\PublishProject;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\Criterion;
use App\Models\Unknown;
use App\Models\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class AccountProjectsTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_account_edit_endpoint_updates_the_authenticated_account(): void
    {
        $account = $this->actingAsAccount();

        $response = $this->postJson('/api/account/edit', [
            'name' => 'Renamed Account',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.name', 'Renamed Account');
        $response->assertJsonPath('data.email', $account->email);

        $this->assertDatabaseHas('accounts', [
            'id' => $account->id,
            'name' => 'Renamed Account',
        ]);
    }

    public function test_account_delete_endpoint_deletes_the_account_and_owned_projects(): void
    {
        $account = Account::factory()->create();

        $ownedProject = Project::factory()->create();
        $this->attachParticipant($account, $ownedProject, Role::OWNER);

        $sharedOwner = Account::factory()->create();
        $sharedProject = Project::factory()->create();
        $this->attachParticipant($sharedOwner, $sharedProject, Role::OWNER);
        $this->attachParticipant($account, $sharedProject, Role::VIEWER);

        $this->actingAsAccount($account);

        $response = $this->postJson('/api/account/delete', [
            'confirmation' => true,
        ]);

        $response->assertNoContent();

        $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
        $this->assertDatabaseMissing('projects', ['id' => $ownedProject->id]);
        $this->assertDatabaseHas('projects', ['id' => $sharedProject->id]);
        $this->assertDatabaseMissing('participants', [
            'account_id' => $account->id,
            'project_id' => $sharedProject->id,
        ]);
    }

    public function test_deleting_an_account_preserves_revisions_and_only_clears_its_own_attribution(): void
    {
        $author = Account::factory()->create();
        $other = Account::factory()->create();
        $project = Project::factory()->create(['name' => 'Original']);

        $this->actingAs($author);
        $project->update(['name' => 'First']);
        $this->actingAs($other);
        $project->update(['name' => 'Second']);

        $revision = $author->revisions()->sole();
        $unrelated = $other->revisions()->sole();
        $author->delete();

        $this->assertNull($revision->refresh()->account_id);
        $this->assertSame('Original', $revision->data['name']);
        $this->assertSame($other->id, $unrelated->refresh()->account_id);
    }

    public function test_projects_browse_endpoint_returns_only_visible_projects_with_aggregate_counts(): void
    {
        $account = Account::factory()->create();

        $alpha = Project::factory()->create(['name' => 'Alpha']);
        $beta = Project::factory()->create(['name' => 'Beta']);
        $hidden = Project::factory()->create(['name' => 'Hidden']);

        $this->attachParticipant($account, $alpha, Role::OWNER);
        $this->attachParticipant($account, $beta, Role::VIEWER);

        $otherAccount = Account::factory()->create();
        $this->attachParticipant($otherAccount, $alpha, Role::VIEWER);

        $feature = Feature::factory()->for($alpha)->create();
        $blockedRequirement = Requirement::factory()->for($feature)->create(['blocked_reason' => 'Waiting on vendor']);
        $openRequirement = Requirement::factory()->for($feature)->create(['blocked_reason' => null]);
        $staleRequirement = Requirement::factory()->for($feature)->create(['blocked_reason' => null]);

        Criterion::factory()->for($blockedRequirement)->create(['is_complete' => true]);
        Criterion::factory()->for($openRequirement)->create(['is_complete' => false]);
        Criterion::factory()->for($staleRequirement)->create(['is_complete' => true]);
        Unknown::factory()->for($blockedRequirement)->create();

        $openRequirement->markVerified();
        $staleRequirement->markVerified();
        $staleRequirement->update(['name' => 'Changed after verification']);

        Feature::factory()->for($hidden)->create();

        $this->actingAsAccount($account);

        $response = $this->getJson('/api/projects');

        $response->assertOk();
        $response->assertJsonPath('data.0.name', 'Alpha');
        $response->assertJsonPath('data.0.requirements_count', 3);
        $response->assertJsonPath('data.0.non_draft_requirements_count', 3);
        $response->assertJsonPath('data.0.blocked_requirements_count', 1);
        $response->assertJsonPath('data.0.unknowns_count', 1);
        $response->assertJsonPath('data.0.criteria_count', 3);
        $response->assertJsonPath('data.0.verified_requirements_count', 1);
        $response->assertJsonMissingPath('data.0.requirements_with_criteria_count');
        $response->assertJsonMissingPath('data.0.requirements_all_criteria_complete_count');
        $response->assertJsonPath('data.0.read_at', null);
        $response->assertJsonPath('data.0.participants.0.account_id', $account->sqid);
        $response->assertJsonMissingPath('data.0.participants.0.account_name');
        $response->assertJsonPath('data.1.name', 'Beta');
        $response->assertJsonPath('meta.total', 2);
    }

    public function test_project_progress_counts_explicit_completion_and_excludes_drafts(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);

        foreach ([false, true] as $is_draft) {
            foreach ([false, true] as $criteria_complete) {
                $requirement = Requirement::factory()->for($fixture['feature'])->create([
                    'is_draft' => $is_draft,
                    'blocked_reason' => null,
                ]);
                Criterion::factory()->for($requirement)->create(['is_complete' => $criteria_complete]);
            }
        }

        $completed = Requirement::factory()->for($fixture['feature'])->create(['blocked_reason' => null]);
        $completed->markVerified();

        $this->getJson('/api/projects')->assertOk()
            ->assertJsonPath('data.0.requirements_count', 6)
            ->assertJsonPath('data.0.non_draft_requirements_count', 4)
            ->assertJsonPath('data.0.verified_requirements_count', 1)
            ->assertJsonMissingPath('data.0.requirements_with_criteria_count')
            ->assertJsonMissingPath('data.0.requirements_all_criteria_complete_count');

        $fixture['requirement']->update(['is_draft' => true]);

        $this->getJson('/api/projects')->assertOk()
            ->assertJsonPath('data.0.requirements_count', 6)
            ->assertJsonPath('data.0.non_draft_requirements_count', 3)
            ->assertJsonPath('data.0.verified_requirements_count', 1);
    }

    public function test_project_with_only_draft_requirements_has_zero_progress_counts(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $fixture['requirement']->update(['is_draft' => true]);
        $fixture['criterion']->update(['is_complete' => true]);

        $this->getJson('/api/projects')->assertOk()
            ->assertJsonPath('data.0.requirements_count', 1)
            ->assertJsonPath('data.0.criteria_count', 1)
            ->assertJsonPath('data.0.non_draft_requirements_count', 0)
            ->assertJsonPath('data.0.verified_requirements_count', 0);
    }

    public function test_projects_browse_endpoint_does_not_include_projects_without_participants(): void
    {
        $account = Account::factory()->create();

        $owned = Project::factory()->create(['name' => 'Owned']);
        $unshared = Project::factory()->create(['name' => 'Unshared']);

        $this->attachParticipant($account, $owned, Role::OWNER);

        $this->actingAsAccount($account);

        $response = $this->getJson('/api/projects');

        $response->assertOk();
        $response->assertJsonPath('meta.total', 1);
        $response->assertJsonPath('data.0.name', 'Owned');
        $response->assertJsonMissing(['name' => $unshared->name]);
    }

    public function test_projects_add_endpoint_creates_a_project_and_attaches_the_authenticated_account_as_owner(): void
    {
        $account = $this->actingAsAccount();

        $response = $this->postJson('/api/projects', [
            'features' => ['Authentication', 'Invoicing'],
            'locale' => 'fr',
            'name' => 'Roadmap',
            'actors' => ['Operators', 'Administrators'],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.name', 'Roadmap');
        $response->assertJsonPath('data.locale', 'fr');

        $project = Project::query()->where('name', 'Roadmap')->firstOrFail();

        $this->assertDatabaseHas('participants', [
            'account_id' => $account->id,
            'project_id' => $project->id,
            'role' => Role::OWNER->value,
        ]);
        $this->assertDatabaseHas('participants', [
            'account_id' => $account->id,
            'project_id' => $project->id,
        ]);
        $this->assertDatabaseMissing('participants', [
            'account_id' => $account->id,
            'project_id' => $project->id,
            'created_at' => null,
        ]);
        $this->assertDatabaseMissing('participants', [
            'account_id' => $account->id,
            'project_id' => $project->id,
            'updated_at' => null,
        ]);
        $this->assertDatabaseHas('actors', [
            'name' => 'Operators',
            'project_id' => $project->id,
            'weight' => 0,
        ]);
        $this->assertDatabaseHas('actors', [
            'name' => 'Administrators',
            'project_id' => $project->id,
            'weight' => 1,
        ]);
        $this->assertDatabaseHas('features', [
            'name' => 'Authentication',
            'project_id' => $project->id,
            'weight' => 0,
        ]);
        $this->assertDatabaseHas('features', [
            'name' => 'Invoicing',
            'project_id' => $project->id,
            'weight' => 1,
        ]);
        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'locale' => 'fr',
        ]);
    }

    public function test_projects_add_endpoint_rejects_an_unsupported_locale(): void
    {
        $this->actingAsAccount();

        $this->postJson('/api/projects', [
            'locale' => 'ja',
            'name' => 'Roadmap',
        ])->assertUnprocessable()->assertJsonValidationErrors('locale');
    }

    public function test_projects_demo_endpoint_sets_participant_timestamps_for_real_accounts(): void
    {
        $account = $this->actingAsAccount();

        $response = $this->postJson('/api/projects/demo');

        $response->assertCreated();

        $project = (new Project())->resolveRouteBinding($response->json('data.id'));

        $this->assertDatabaseHas('participants', [
            'account_id' => $account->id,
            'project_id' => $project->id,
            'role' => Role::OWNER->value,
        ]);
        $this->assertDatabaseMissing('participants', [
            'account_id' => $account->id,
            'project_id' => $project->id,
            'created_at' => null,
        ]);
        $this->assertDatabaseMissing('participants', [
            'account_id' => $account->id,
            'project_id' => $project->id,
            'updated_at' => null,
        ]);
    }

    public function test_projects_read_endpoint_returns_hydrated_data_to_participants_and_forbids_outsiders(): void
    {
        $fixture = $this->createProjectFixture(Role::VIEWER);

        $this->actingAsAccount($fixture['account']);

        $response = $this->getJson('/api/projects/' . $fixture['project']->sqid . '?hydrate=1');

        $response->assertOk();
        $response->assertJsonPath('data.id', $fixture['project']->sqid);
        $response->assertJsonPath('data.actors.0.id', $fixture['projectActor']->sqid);
        $response->assertJsonPath('data.features.0.id', $fixture['feature']->sqid);
        $response->assertJsonPath('data.features.0.requirements.0.id', $fixture['requirement']->sqid);
        $response->assertJsonPath('data.features.0.requirements.0.assignments.0.actor_id', $fixture['projectActor']->sqid);
        $response->assertJsonPath('data.features.0.requirements.0.criteria.0.id', $fixture['criterion']->sqid);
        $response->assertJsonPath('data.features.0.requirements.0.unknowns.0.id', $fixture['unknown']->sqid);
        $response->assertJsonMissingPath('data.participants.0.account_name');
        $response->assertJsonPath('data.read_at', null);

        $outsider = Account::factory()->create();
        $this->actingAsAccount($outsider);

        $this->getJson('/api/projects/' . $fixture['project']->sqid . '')->assertNotFound();
    }

    public function test_read_tracking_only_acknowledges_the_activity_seen_by_the_current_collaborator(): void
    {
        $fixture = $this->createProjectFixture(Role::VIEWER);
        $project = $fixture['project'];
        $editor = Account::factory()->create();
        $other = $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($fixture['account']);

        $url = '/api/projects/' . $project->sqid;
        $seen = $this->getJson($url . '?hydrate=1')->assertOk()->json('data.activity_at');
        $requirement_updated_at = $fixture['requirement']->updated_at->toJSON();

        $this->travel(1)->minute();
        $this->actingAsAccount($editor);
        $this->postJson('/api/criteria/' . $fixture['criterion']->sqid . '/edit', [
            'name' => 'Changed since opening',
        ])->assertOk();
        $latest = $project->fresh()->activity_at->toJSON();
        $this->assertNotSame($seen, $latest);
        $this->assertSame($latest, $other->fresh()->read_at->toJSON());
        $this->assertTrue($other->updated_at->equalTo($other->fresh()->updated_at));
        $this->assertNull($fixture['participant']->fresh()->read_at);

        $this->actingAsAccount($fixture['account']);
        $this->postJson($url . '/read', ['activity_at' => $seen])->assertNoContent();
        $this->getJson('/api/projects')->assertOk()
            ->assertJsonPath('data.0.activity_at', $latest)
            ->assertJsonPath('data.0.read_at', $seen);

        $this->postJson($url . '/read', ['activity_at' => $latest])->assertNoContent();
        $this->postJson($url . '/read', ['activity_at' => $seen])->assertNoContent();
        $this->getJson($url . '?hydrate=1')->assertOk()
            ->assertJsonPath('data.activity_at', $latest)
            ->assertJsonMissingPath('data.features.0.requirements.0.activity_at')
            ->assertJsonPath('data.features.0.requirements.0.updated_at', $requirement_updated_at)
            ->assertJsonPath('data.read_at', $latest);
        $this->assertSame($latest, $other->fresh()->read_at->toJSON());
    }

    public function test_read_tracking_rejects_future_activity_and_non_collaborators(): void
    {
        $fixture = $this->createProjectFixture();
        $project = $fixture['project'];
        $url = '/api/projects/' . $project->sqid . '/read';
        $this->actingAsAccount($fixture['account']);
        $this->postJson($url, ['activity_at' => now()->addDay()->toJSON()])
            ->assertUnprocessable()->assertJsonValidationErrors('activity_at');

        $this->actingAsAccount(Account::factory()->create());
        $this->postJson($url)->assertNotFound();
        PublishProject::run($project, 'public-project');
        $this->postJson($url)->assertForbidden();
        $this->assertNull($fixture['participant']->fresh()->read_at);
    }

    public function test_projects_read_endpoint_returns_not_found_for_malformed_ids(): void
    {
        $this->actingAsAccount();

        $this->getJson('/api/projects/not-an-id')->assertNotFound();
    }

    public function test_projects_edit_endpoint_allows_editors_and_forbids_viewers(): void
    {
        $project = Project::factory()->create(['name' => 'Before']);

        $editor = Account::factory()->create();
        $viewer = Account::factory()->create();

        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->attachParticipant($viewer, $project, Role::VIEWER);

        $this->actingAsAccount($editor);

        $this->postJson('/api/projects/' . $project->sqid . '/edit', [
            'description' => 'Updated description',
            'locale' => 'fr',
            'name' => 'After',
        ])->assertOk()->assertJsonPath('data.locale', 'fr');

        $this->assertTrue($editor->participants()->sole()->read_at->equalTo($project->fresh()->activity_at));
        $this->assertNull($viewer->participants()->sole()->read_at);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'description' => 'Updated description',
            'locale' => 'fr',
            'name' => 'After',
        ]);

        $this->actingAsAccount($viewer);

        $this->postJson('/api/projects/' . $project->sqid . '/edit', [
            'name' => 'Blocked',
        ])->assertForbidden();
    }

    public function test_projects_edit_endpoint_rejects_an_unsupported_locale(): void
    {
        $project = Project::factory()->create();
        $owner = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->actingAsAccount($owner);

        $this->postJson('/api/projects/' . $project->sqid . '/edit', [
            'locale' => 'ja',
            'name' => $project->name,
        ])->assertUnprocessable()->assertJsonValidationErrors('locale');
    }

    public function test_organise_preserves_completion_of_an_unchanged_requirement(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $project = Project::factory()->create();
        $feature = Feature::factory()->for($project)->create();
        $requirement = Requirement::factory()->for($feature)->create(['weight' => 0]);
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $this->travelTo('2026-08-18 10:01:00');
        $requirement->markVerified();
        $activity = $requirement->fresh()->updated_at;

        $this->travelTo('2026-08-18 10:02:00');
        $this->postJson('/api/projects/' . $project->sqid . '/organise', [
            'requirements' => [['id' => $requirement->sqid, 'feature_id' => $feature->sqid, 'weight' => 0]],
        ])->assertOk();

        $this->assertTrue($requirement->fresh()->is_verified);
        $this->assertTrue($requirement->fresh()->updated_at->equalTo($activity));
    }

    public function test_organise_move_updates_project_activity(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $project = Project::factory()->create();
        $features = Feature::factory()->count(2)->for($project)->create();
        $requirement = Requirement::factory()->for($features[0])->create(['weight' => 5]);
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $this->travelTo('2026-08-18 10:01:00');
        $this->postJson('/api/projects/' . $project->sqid . '/organise', [
            'requirements' => [['id' => $requirement->sqid, 'feature_id' => $features[1]->sqid, 'weight' => 3]],
        ])->assertOk();

        $this->assertSame($features[1]->id, $requirement->fresh()->feature_id);
        $this->assertSame(3, $requirement->fresh()->weight);
        $this->assertTrue($project->activity_at->equalTo(now()));
        $this->assertTrue($requirement->fresh()->updated_at->equalTo(now()));
    }

    public function test_organise_project_moves_and_orders_items_in_one_request(): void
    {
        $project = Project::factory()->create();
        $features = Feature::factory()->count(2)->for($project)->create();
        $requirement = Requirement::factory()->for($features[0])->create();
        $actor = Actor::factory()->for($project)->create();
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $this->postJson('/api/projects/' . $project->sqid . '/organise', [
            'actors' => [['id' => $actor->sqid, 'weight' => 2]],
            'features' => [['id' => $features[1]->sqid, 'weight' => 0]],
            'requirements' => [['id' => $requirement->sqid, 'feature_id' => $features[1]->sqid, 'weight' => 3]],
        ])->assertOk()->assertJsonFragment([
            'id' => $requirement->sqid, 'feature_id' => $features[1]->sqid, 'weight' => 3,
        ]);

        $this->assertSame(2, $actor->fresh()->weight);
        $this->assertSame(0, $features[1]->fresh()->weight);
        $this->assertSame($features[1]->id, $requirement->fresh()->feature_id);
        $this->assertSame(3, $requirement->fresh()->weight);
    }

    public function test_organise_rejects_foreign_items_without_changing_the_project(): void
    {
        $fixture = $this->createProjectFixture();
        $foreign = $this->createProjectFixture();
        $fixture['projectActor']->update(['weight' => 5]);
        $this->actingAsAccount($fixture['account']);

        $invalid = [
            'actors.0.id' => ['actors' => [['id' => $foreign['projectActor']->sqid, 'weight' => 1]]],
            'features.0.id' => ['features' => [['id' => $foreign['feature']->sqid, 'weight' => 1]]],
            'requirements.0.id' => ['requirements' => [['id' => $foreign['requirement']->sqid, 'feature_id' => $fixture['feature']->sqid, 'weight' => 1]]],
            'requirements.0.feature_id' => ['requirements' => [['id' => $fixture['requirement']->sqid, 'feature_id' => $foreign['feature']->sqid, 'weight' => 1]]],
        ];

        foreach ($invalid as $field => $items) {
            $items['actors'][] = ['id' => $fixture['projectActor']->sqid, 'weight' => 2];

            $this->postJson('/api/projects/' . $fixture['project']->sqid . '/organise', $items)
                ->assertUnprocessable()
                ->assertOnlyJsonValidationErrors([$field]);

            $this->assertSame(5, $fixture['projectActor']->fresh()->weight);
            $this->assertSame($fixture['feature']->id, $fixture['requirement']->fresh()->feature_id);
            $this->assertSame($foreign['feature']->id, $foreign['requirement']->fresh()->feature_id);
        }
    }

    public function test_organise_rejects_unexpected_item_fields(): void
    {
        $fixture = $this->createProjectFixture();
        $actor = $fixture['projectActor'];
        $original_name = $actor->name;
        $this->actingAsAccount($fixture['account']);

        $this->postJson('/api/projects/' . $fixture['project']->sqid . '/organise', [
            'actors' => [['id' => $actor->sqid, 'weight' => 1, 'name' => 'Unexpected change']],
        ])->assertUnprocessable()->assertJsonValidationErrors('actors.0');

        $this->assertSame($original_name, $actor->fresh()->name);
    }

    public function test_reorder_endpoints_allow_editors_and_forbid_viewers(): void
    {
        $project = Project::factory()->create();
        $actor = Actor::factory()->for($project)->create(['weight' => 1]);
        $feature = Feature::factory()->for($project)->create(['weight' => 1]);
        $requirement = Requirement::factory()->for($feature)->create(['weight' => 1]);
        $editor = Account::factory()->create();
        $viewer = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->attachParticipant($viewer, $project, Role::VIEWER);

        $requests = [
            ['/api/projects/' . $project->sqid . '/actors/reorder', ['actors' => [$actor->sqid]]],
            ['/api/projects/' . $project->sqid . '/features/reorder', ['features' => [$feature->sqid]]],
            ['/api/features/' . $feature->sqid . '/requirements/reorder', ['requirements' => [$requirement->sqid]]],
            ['/api/projects/' . $project->sqid . '/requirements/move', ['requirements' => []]],
        ];
        $this->actingAsAccount($editor);
        foreach ($requests as [$url, $payload]) {
            $this->postJson($url, $payload)->assertOk();
        }
        $this->assertSame(0, $actor->fresh()->weight);
        $this->assertSame(0, $feature->fresh()->weight);
        $this->assertSame(0, $requirement->fresh()->weight);

        $this->actingAsAccount($viewer);
        foreach ($requests as [$url, $payload]) {
            $this->postJson($url, $payload)->assertForbidden();
        }
    }

    public function test_reorder_rejects_duplicates_and_ignores_foreign_ids(): void
    {
        $project = Project::factory()->create();
        $actor = Actor::factory()->for($project)->create(['weight' => 4]);
        $foreign_actor = Actor::factory()->for(Project::factory())->create();
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $url = '/api/projects/' . $project->sqid . '/actors/reorder';
        $this->postJson($url, ['actors' => [$actor->sqid, $actor->sqid]])->assertUnprocessable();
        $this->assertSame(4, $actor->fresh()->weight);
        $this->postJson($url, ['actors' => [$foreign_actor->sqid, $actor->sqid]])->assertOk();
        $this->assertSame(1, $actor->fresh()->weight);
        $this->assertNull($foreign_actor->fresh()->weight);
    }

    public function test_move_then_reorder_requirements(): void
    {
        $project = Project::factory()->create();
        $features = Feature::factory()->count(2)->for($project)->create();
        $first = Requirement::factory()->for($features[0])->create(['weight' => 7]);
        $second = Requirement::factory()->for($features[0])->create(['weight' => 7]);
        $omitted = Requirement::factory()->for($features[1])->create(['weight' => 7]);
        $untouched = Requirement::factory()->for($features[0])->create(['weight' => 7]);
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $this->postJson('/api/projects/' . $project->sqid . '/requirements/move', ['requirements' => [
            ['id' => $second->sqid, 'feature_id' => $features[1]->sqid],
            ['id' => $first->sqid, 'feature_id' => $features[1]->sqid],
        ]])->assertOk();
        $this->postJson('/api/features/' . $features[1]->sqid . '/requirements/reorder', [
            'requirements' => [$second->sqid, $first->sqid],
        ])->assertOk();
        $this->assertSame($features[1]->id, $first->fresh()->feature_id);
        $this->assertSame(1, $first->fresh()->weight);
        $this->assertSame(0, $second->fresh()->weight);
        $this->assertNull($omitted->fresh()->weight);
        $this->assertSame(7, $untouched->fresh()->weight);
    }

    public function test_edit_and_bulk_move_update_project_activity(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $project = Project::factory()->create();
        $features = Feature::factory()->count(2)->for($project)->create();
        $requirement = Requirement::factory()->for($features[0])->create(['weight' => 5]);
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $this->travelTo('2026-08-18 10:01:00');
        $this->postJson('/api/requirements/' . $requirement->sqid . '/edit', [
            'feature_id' => $features[1]->sqid,
        ])->assertOk();
        $this->assertNull($requirement->fresh()->weight);
        $this->assertTrue($project->activity_at->equalTo(now()));
        $this->assertTrue($requirement->fresh()->updated_at->equalTo(now()));

        $this->travelTo('2026-08-18 10:02:00');
        $this->postJson('/api/projects/' . $project->sqid . '/requirements/move', [
            'requirements' => [['id' => $requirement->sqid, 'feature_id' => $features[0]->sqid]],
        ])->assertOk();
        $this->assertTrue($project->activity_at->equalTo(now()));
        $this->assertTrue($requirement->fresh()->updated_at->equalTo(now()));
    }

    public function test_move_requirements_applies_only_scoped_moves(): void
    {
        $project = Project::factory()->create();
        $features = Feature::factory()->count(2)->for($project)->create();
        $requirement = Requirement::factory()->for($features[0])->create(['weight' => 5]);
        $omitted = Requirement::factory()->for($features[0])->create(['weight' => 7]);
        $foreign_feature = Feature::factory()->for(Project::factory())->create();
        $foreign = Requirement::factory()->for($foreign_feature)->create(['weight' => 9]);
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $url = '/api/projects/' . $project->sqid . '/requirements/move';
        $this->postJson($url, ['requirements' => [
            ['id' => $requirement->sqid, 'feature_id' => $features[1]->sqid, 'weight' => 3],
        ]])->assertUnprocessable();
        $this->assertSame($features[0]->id, $requirement->fresh()->feature_id);

        $this->postJson($url, ['requirements' => [
            ['id' => $foreign->sqid, 'feature_id' => $features[1]->sqid],
            ['id' => $requirement->sqid, 'feature_id' => $features[1]->sqid],
        ]])->assertOk()->assertJsonPath('data.0.id', $requirement->sqid)
            ->assertJsonPath('data.0.weight', null)
            ->assertJsonCount(1, 'data');

        $this->assertSame($features[1]->id, $requirement->fresh()->feature_id);
        $this->assertNull($requirement->fresh()->weight);
        $this->assertSame($requirement->title, $requirement->fresh()->title);
        $this->assertSame(7, $omitted->fresh()->weight);
        $this->assertSame(9, $foreign->fresh()->weight);

        $this->postJson($url, ['requirements' => [
            ['id' => $requirement->sqid, 'feature_id' => $foreign_feature->sqid],
        ]])->assertOk();
        $this->assertSame($features[1]->id, $requirement->fresh()->feature_id);
        $this->assertNull($requirement->fresh()->weight);

    }

    public function test_edit_move_preserves_an_explicit_weight(): void
    {
        $project = Project::factory()->create();
        $features = Feature::factory()->count(2)->for($project)->create();
        $requirement = Requirement::factory()->for($features[0])->create(['weight' => 5]);
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $this->postJson('/api/requirements/' . $requirement->sqid . '/edit', [
            'feature_id' => $features[1]->sqid,
            'weight' => 3,
        ])->assertOk();
        $this->assertSame(3, $requirement->fresh()->weight);
    }

    public function test_reorder_requirements_only_changes_features_containing_listed_requirements(): void
    {
        $project = Project::factory()->create();
        $features = Feature::factory()->count(3)->for($project)->create();
        $first = Requirement::factory()->for($features[0])->create(['weight' => 8]);
        $second = Requirement::factory()->for($features[0])->create(['weight' => 8]);
        $omitted = Requirement::factory()->for($features[0])->create(['weight' => 8]);
        $other = Requirement::factory()->for($features[1])->create(['weight' => 8]);
        $untouched = Requirement::factory()->for($features[2])->create(['weight' => 8]);
        $editor = Account::factory()->create();
        $this->attachParticipant($editor, $project, Role::EDITOR);
        $this->actingAsAccount($editor);

        $this->postJson('/api/features/' . $features[0]->sqid . '/requirements/reorder', [
            'requirements' => [$second->sqid, $first->sqid],
        ])->assertOk();

        $this->assertSame(0, $second->fresh()->weight);
        $this->assertSame(1, $first->fresh()->weight);
        $this->assertSame(8, $other->fresh()->weight);
        $this->assertNull($omitted->fresh()->weight);
        $this->assertSame(8, $untouched->fresh()->weight);
    }

    public function test_reorder_actions_accept_lists_longer_than_255(): void
    {
        $ids = range(1, 257);
        foreach ([
            [new \App\Actions\Actors\ReorderActors(), 'actors', $ids],
            [new \App\Actions\Features\ReorderFeatures(), 'features', $ids],
            [new \App\Actions\Requirements\ReorderRequirements(), 'requirements', $ids],
        ] as [$action, $key, $items]) {
            $this->assertFalse(\Validator::make([$key => $items], $action->rules())->fails());
        }
    }

    public function test_archived_projects_reject_project_and_child_updates(): void
    {
        $project = Project::factory()->archived()->create(['name' => 'Before']);
        $feature = Feature::factory()->for($project)->create(['name' => 'Feature before', 'weight' => 1]);
        $owner = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->actingAsAccount($owner);

        $this->postJson('/api/projects/' . $project->sqid . '/edit', [
            'name' => 'After',
        ])->assertForbidden();

        $this->postJson('/api/projects/' . $project->sqid . '/features/reorder', [
            'features' => [
                $feature->sqid,
            ],
        ])->assertForbidden();

        $this->postJson('/api/features/' . $feature->sqid . '/edit', [
            'name' => 'Feature after',
        ])->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'name' => 'Before',
        ]);
        $this->assertDatabaseHas('features', [
            'id' => $feature->id,
            'name' => 'Feature before',
            'weight' => 1,
        ]);
    }

    public function test_migration_purges_only_previously_deleted_projects(): void
    {
        $active = Project::factory()->published('active')->create();
        // This migration runs before the revisions table exists.
        $deleted = Project::factory()->published('former')->createQuietly();
        $deleted->deleteQuietly();
        $this->assertSoftDeleted($deleted);
        $this->assertDatabaseHas('slugs', ['name' => 'former', 'project_id' => $deleted->id]);

        (require database_path('migrations/2026_12_19_213658_purge_soft_deleted_projects.php'))->up();

        $this->assertModelExists($active);
        $this->assertDatabaseMissing('projects', ['id' => $deleted->id]);
        $this->assertDatabaseHas('slugs', ['name' => 'former', 'project_id' => null]);
        $this->assertDatabaseHas('slugs', ['name' => 'active', 'project_id' => $active->id]);
    }

    public function test_projects_delete_endpoint_requires_owner_role(): void
    {
        $project = Project::factory()->create();

        $owner = Account::factory()->create();
        $editor = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->attachParticipant($editor, $project, Role::EDITOR);

        $this->actingAsAccount($editor);
        $this->postJson('/api/projects/' . $project->sqid . '/delete')->assertForbidden();

        $this->actingAsAccount($owner);
        $this->postJson('/api/projects/' . $project->sqid . '/delete')->assertNoContent();

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }

    public function test_projects_delete_endpoint_hard_deletes_nested_specification_items(): void
    {
        $fixture = $this->createProjectFixture();

        $fixture['requirement']->delete();

        $this->actingAsAccount($fixture['account']);
        $this->postJson('/api/projects/' . $fixture['project']->sqid . '/delete')->assertNoContent();

        $this->assertDatabaseMissing('projects', ['id' => $fixture['project']->id]);
        $this->assertDatabaseMissing('revisions', ['project_id' => $fixture['project']->id]);
        $this->assertDatabaseMissing('features', ['id' => $fixture['feature']->id]);
        $this->assertDatabaseMissing('requirements', ['id' => $fixture['requirement']->id]);
        $this->assertDatabaseMissing('assignments', ['id' => $fixture['assignment']->id]);
        $this->assertDatabaseMissing('criteria', ['id' => $fixture['criterion']->id]);
        $this->assertDatabaseMissing('unknowns', ['id' => $fixture['unknown']->id]);
        $this->assertDatabaseMissing('actors', ['id' => $fixture['projectActor']->id]);
    }

    public function test_projects_archive_endpoint_requires_owner_role(): void
    {
        $project = Project::factory()->create();

        $owner = Account::factory()->create();
        $viewer = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->attachParticipant($viewer, $project, Role::VIEWER);

        $this->actingAsAccount($owner);

        $response = $this->postJson('/api/projects/' . $project->sqid . '/archive');

        $response->assertOk();
        $response->assertJsonPath('data.id', $project->sqid);
        $this->assertNotNull($response->json('data.archived_at'));
        $this->assertNotNull($project->fresh()->archived_at);

        $project->restore();

        $this->actingAsAccount($viewer);

        $this->postJson('/api/projects/' . $project->sqid . '/archive')->assertForbidden();
        $this->assertNull($project->fresh()->archived_at);
    }

    public function test_projects_archive_endpoint_preserves_existing_archive_date(): void
    {
        $archivedAt = now()->subDay()->startOfSecond();
        $project = Project::factory()->create(['archived_at' => $archivedAt]);
        $owner = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->actingAsAccount($owner);

        $this->postJson('/api/projects/' . $project->sqid . '/archive')
            ->assertOk();

        $this->assertTrue($project->fresh()->archived_at->equalTo($archivedAt));
    }

    public function test_projects_restore_endpoint_requires_owner_role(): void
    {
        $project = Project::factory()->archived()->create();

        $owner = Account::factory()->create();
        $viewer = Account::factory()->create();

        $this->attachParticipant($owner, $project, Role::OWNER);
        $this->attachParticipant($viewer, $project, Role::VIEWER);

        $this->actingAsAccount($owner);

        $response = $this->postJson('/api/projects/' . $project->sqid . '/restore');

        $response->assertOk();
        $response->assertJsonPath('data.id', $project->sqid);
        $response->assertJsonPath('data.archived_at', null);
        $this->assertNull($project->fresh()->archived_at);

        $project = $project->fresh();
        $project->archive();

        $this->actingAsAccount($viewer);

        $this->postJson('/api/projects/' . $project->sqid . '/restore')->assertForbidden();
        $this->assertNotNull($project->fresh()->archived_at);
    }

    public function test_fetching_project_changes_uses_the_project_from_the_url(): void
    {
        $this->travelTo('2026-01-01 00:00:00');

        $fixture = $this->createProjectFixture();
        $since = now()->toISOString();

        $this->travelTo('2026-01-01 00:01:00');
        $fixture['feature']->update(['name' => 'Updated feature']);

        $this->actingAsAccount($fixture['account']);

        $this->getJson('/api/projects/' . $fixture['project']->sqid . '/changes?since=' . urlencode($since))
            ->assertOk()
            ->assertJsonPath('data.features.0.id', $fixture['feature']->sqid)
            ->assertJsonPath('data.features.0.name', 'Updated feature')
            ->assertJsonMissingPath('data.actors')
            ->assertJsonMissingPath('data.project');

        $this->travelBack();
    }

    public function test_project_changes_distinguish_new_and_updated_items_within_a_second(): void
    {
        $this->travelTo('2026-01-01 10:00:00.123456');
        $fixture = $this->createProjectFixture();
        $since = now()->toISOString();
        $this->travelTo(now()->addMicrosecond());
        $fixture['feature']->update(['name' => 'Edited']);
        $actor = Actor::factory()->for($fixture['project'])->create();

        $this->actingAsAccount($fixture['account']);
        $this->getJson('/api/projects/' . $fixture['project']->sqid . '/changes?since=' . urlencode($since))
            ->assertOk()
            ->assertJsonPath('data.features.0.name', 'Edited')
            ->assertJsonMissingPath('data.features.0.description')
            ->assertJsonCount(1, 'data.actors')
            ->assertJsonPath('data.actors.0.name', $actor->name)
            ->assertJsonMissingPath('data.project');
    }

    public function test_fetching_project_changes_returns_empty_collections_when_project_is_unchanged(): void
    {
        $this->travelTo('2026-01-01 00:00:00');

        $fixture = $this->createProjectFixture();
        $since = now()->toISOString();

        $this->actingAsAccount($fixture['account']);

        $this->getJson('/api/projects/' . $fixture['project']->sqid . '/changes?since=' . urlencode($since))
            ->assertOk()
            ->assertJsonPath('data', []);

        $this->travelBack();
    }

    public function test_fetching_project_changes_rejects_unauthorized_projects(): void
    {
        $fixture = $this->createProjectFixture();
        $otherAccount = Account::factory()->create();

        $this->actingAsAccount($otherAccount);

        $this->getJson('/api/projects/' . $fixture['project']->sqid . '/changes?since=' . urlencode(now()->toISOString()))
            ->assertNotFound();
    }

    public function test_project_changes_accept_the_purge_boundary_even_with_no_retained_revisions(): void
    {
        $this->travelTo('2026-01-01 10:00:00.123456');
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $project = $fixture['project'];
        $this->travel(1)->day();
        $project->purgeHistoryBefore(now());
        $cutoff = now()->startOfSecond();
        $url = '/api/projects/' . $project->sqid . '/changes?since=';

        $this->getJson($url . urlencode($cutoff->copy()->subMicrosecond()->toISOString()))
            ->assertUnprocessable()->assertJsonValidationErrors('since');
        $this->getJson($url . urlencode($cutoff->toISOString()))->assertOk()->assertJsonPath('data', []);
    }

    public function test_project_changes_reject_checkpoints_without_retained_history(): void
    {
        $this->freezeSecond();
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $project = $fixture['project'];
        $project->revisions()->delete();
        $url = '/api/projects/' . $project->sqid . '/changes?since=' . urlencode(now()->toISOString());

        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('since');

        $this->travel(1)->second();
        $fixture['criterion']->update(['name' => 'First retained change']);
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('since');
    }

    public function test_fetching_project_changes_rejects_a_future_since_timestamp(): void
    {
        $fixture = $this->createProjectFixture();

        $this->actingAsAccount($fixture['account']);

        $this->getJson('/api/projects/' . $fixture['project']->sqid . '/changes?since=' . urlencode(now()->addSecond()->toISOString()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('since');
    }
}
