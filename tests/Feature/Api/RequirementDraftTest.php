<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Enums\RequirementState;
use App\Http\Resources\RequirementResource;
use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class RequirementDraftTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_requirement_state_tracks_the_workflow(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $this->actingAsAccount($fixture['account']);
        $requirement = $fixture['requirement'];
        $requirement->update(['blocked_reason' => null, 'is_draft' => false]);
        $this->assertSame(RequirementState::OPEN, $requirement->fresh()->state);
        $fixture['criterion']->update(['is_complete' => true]);
        $this->assertSame(RequirementState::IMPLEMENTED, $requirement->fresh()->state);
        $this->travel(1)->minutes();
        $requirement->fresh()->complete();
        $this->assertSame(RequirementState::COMPLETE, $requirement->fresh()->state);
        $requirement->fresh()->update(['blocked_reason' => 'Waiting']);
        $this->assertSame(RequirementState::BLOCKED, $requirement->fresh()->state);
        $requirement->fresh()->update(['is_draft' => true]);
        $this->assertSame(RequirementState::DRAFT, $requirement->fresh()->state);
        $requirement->fresh()->update(['is_draft' => false, 'blocked_reason' => null]);
        $fixture['criterion']->delete();
        $this->assertSame(RequirementState::OPEN, $requirement->fresh()->state);
    }

    public function test_completion_requires_all_existing_criteria_to_be_met(): void
    {
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $fixture['requirement']->update(['blocked_reason' => null, 'is_draft' => false]);
        $this->actingAsAccount($fixture['account']);
        $url = '/api/requirements/' . $fixture['requirement']->sqid . '/complete';

        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('requirement');
        $this->assertNull($fixture['requirement']->fresh()->completed_at);

        $fixture['criterion']->update(['is_complete' => true]);
        $this->postJson($url)->assertOk();
        $this->assertNotNull($fixture['requirement']->fresh()->completed_at);
    }

    public function test_requirement_without_criteria_can_be_completed(): void
    {
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $fixture['requirement']->update(['blocked_reason' => null, 'is_draft' => false]);
        $fixture['criterion']->delete();
        $this->actingAsAccount($fixture['account']);

        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/complete')->assertOk();
        $this->assertNotNull($fixture['requirement']->fresh()->completed_at);
    }

    public function test_unchanged_requirement_and_children_do_not_update_activity(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $this->actingAsAccount($fixture['account']);
        $this->travelTo('2026-08-18 10:01:00');
        $fixture['requirement']->fresh()->complete();
        $activity = $fixture['requirement']->fresh()->activity_at;

        $payload = [
            'name' => $fixture['requirement']->name,
            'actor_ids' => [$fixture['projectActor']->sqid],
            'criteria' => [['id' => $fixture['criterion']->sqid, 'name' => $fixture['criterion']->name, 'is_complete' => false]],
            'unknowns' => [['id' => $fixture['unknown']->sqid, 'name' => $fixture['unknown']->name]],
        ];
        $this->travelTo('2026-08-18 10:02:00');
        $url = '/api/requirements/' . $fixture['requirement']->sqid . '/edit';
        $this->postJson($url, $payload)->assertOk();
        $this->assertTrue($fixture['requirement']->fresh()->is_complete);
        $this->assertTrue($fixture['requirement']->fresh()->activity_at->equalTo($activity));

        $payload['criteria'][0]['name'] = 'Changed criterion';
        $this->postJson($url, $payload)->assertOk();
        $this->assertSame('Changed criterion', $fixture['criterion']->fresh()->name);
        $this->assertFalse($fixture['requirement']->fresh()->is_complete);
    }

    public function test_requirements_can_be_created_as_drafts(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);

        $this->postJson('/api/requirements', [
            'feature_id' => $fixture['feature']->sqid,
            'name' => 'plan the next phase',
            'is_draft' => true,
        ])->assertOk()->assertJsonPath('data.is_draft', true);

        $this->assertDatabaseHas('requirements', ['name' => 'plan the next phase', 'is_draft' => true]);
    }

    public function test_partial_requirement_edit_preserves_omitted_fields_and_children(): void
    {
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $this->actingAsAccount($fixture['account']);
        $originalDescription = $fixture['requirement']->description;

        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', [
            'name' => 'updated action',
        ])->assertOk();

        $this->assertSame('updated action', $fixture['requirement']->fresh()->name);
        $this->assertSame($originalDescription, $fixture['requirement']->fresh()->description);
        $this->assertDatabaseHas('assignments', ['id' => $fixture['assignment']->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('criteria', ['id' => $fixture['criterion']->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('unknowns', ['id' => $fixture['unknown']->id, 'deleted_at' => null]);

        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', [
            'name' => '',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', [
            'criteria' => [['is_complete' => true]],
        ])->assertUnprocessable()->assertJsonValidationErrors('criteria.0.name');
    }

    public function test_draft_can_be_toggled_when_editing(): void
    {
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $this->actingAsAccount($fixture['account']);

        foreach ([true, false] as $isDraft) {
            $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', [
                ...$this->editPayload($fixture),
                'is_draft' => $isDraft,
            ])->assertOk()->assertJsonPath('data.is_draft', $isDraft);

            $this->assertSame($isDraft, $fixture['requirement']->fresh()->is_draft);
        }
    }

    public function test_create_and_edit_allow_drafts_with_completed_criteria(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $payload = [
            ...$this->editPayload($fixture),
            'is_draft' => true,
            'criteria' => [['name' => 'Finished criterion', 'is_complete' => true]],
        ];

        $this->postJson('/api/requirements', $payload)
            ->assertOk()->assertJsonPath('data.is_draft', true)->assertJsonPath('data.completed_at', null);
        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', $payload)
            ->assertOk()->assertJsonPath('data.is_draft', true)->assertJsonPath('data.completed_at', null);

        $this->assertTrue($fixture['requirement']->fresh()->is_draft);
        $this->assertFalse($fixture['requirement']->fresh()->is_complete);
        $this->assertDatabaseCount('requirements', 2);
    }

    public function test_editing_can_preserve_or_remove_an_existing_draft_after_criteria_are_completed(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $fixture['requirement']->update(['is_draft' => true]);
        $fixture['criterion']->update(['is_complete' => true]);

        foreach ([true, false] as $isDraft) {
            $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', [
                ...$this->editPayload($fixture),
                'is_draft' => $isDraft,
            ])->assertOk()->assertJsonPath('data.is_draft', $isDraft);
        }
    }

    private function editPayload(array $fixture): array
    {
        return [
            'feature_id' => $fixture['feature']->sqid,
            'name' => $fixture['requirement']->name,
            'actor_ids' => [],
            'blocked_reason' => null,
            'description' => null,
            'source' => null,
            'unknowns' => [],
            'criteria' => [[
                'id' => $fixture['criterion']->sqid,
                'name' => $fixture['criterion']->name,
                'is_complete' => $fixture['criterion']->is_complete,
            ]],
        ];
    }

    public function test_draft_defaults_to_a_boolean_false(): void
    {
        $fixture = $this->createProjectFixture();
        $this->assertFalse((new RequirementResource($fixture['requirement']))->resolve()['is_draft']);

        $requirement = $fixture['requirement']->fresh();

        $this->assertFalse($requirement->is_draft);
        $this->assertFalse((new RequirementResource($requirement))->resolve()['is_draft']);
    }

    public function test_editors_can_toggle_draft_while_preserving_the_blocked_reason(): void
    {
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $this->actingAsAccount($fixture['account']);
        $requirement = $fixture['requirement'];
        $requirement->update(['blocked_reason' => 'Waiting for details']);

        foreach ([true, false] as $isDraft) {
            $this->postJson('/api/requirements/' . $requirement->sqid . '/draft', ['is_draft' => $isDraft])
                ->assertOk()
                ->assertJsonPath('data.is_draft', $isDraft)
                ->assertJsonPath('data.blocked_reason', 'Waiting for details');

            $this->assertSame($isDraft, $requirement->fresh()->is_draft);
        }
    }

    public function test_completed_requirements_cannot_be_marked_as_draft(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $fixture['requirement']->update(['blocked_reason' => null]);
        $this->travelTo('2026-08-18 10:01:00');
        $fixture['requirement']->complete();
        $completed_at = $fixture['requirement']->completed_at->toJSON();

        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/draft', ['is_draft' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('is_draft');
        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', [
            ...$this->editPayload($fixture),
            'name' => 'Rejected name',
            'is_draft' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('is_draft');

        $requirement = $fixture['requirement']->fresh();
        $this->assertFalse($requirement->is_draft);
        $this->assertTrue($requirement->is_complete);
        $this->assertSame($completed_at, $requirement->completed_at->toJSON());
        $this->assertSame($fixture['requirement']->name, $requirement->name);
        $this->travelBack();
    }

    public function test_api_completion_clears_draft_and_preserves_activity_and_criteria(): void
    {
        $this->travelTo('2026-08-18 10:00:00');
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $fixture['criterion']->update(['is_complete' => true]);
        $this->actingAsAccount($fixture['account']);
        $fixture['requirement']->update(['is_draft' => true, 'blocked_reason' => null]);
        $activity_at = $fixture['requirement']->activity_at->toJSON();

        $this->travelTo('2026-08-18 10:01:00');
        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/complete')
            ->assertOk()
            ->assertJsonPath('data.is_draft', false)
            ->assertJsonPath('data.activity_at', $activity_at)
            ->assertJsonPath('data.completed_at', now()->toJSON());

        $this->assertTrue($fixture['requirement']->fresh()->is_complete);
        $this->assertTrue($fixture['criterion']->fresh()->is_complete);
        $this->travelBack();
    }

    public function test_blocked_draft_cannot_be_completed_by_api(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $fixture['requirement']->update(['is_draft' => true, 'blocked_reason' => 'Waiting on access']);
        $activity_at = $fixture['requirement']->fresh()->activity_at->toJSON();

        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/complete')
            ->assertUnprocessable()->assertJsonValidationErrors('requirement');

        $requirement = $fixture['requirement']->fresh();
        $this->assertTrue($requirement->is_draft);
        $this->assertNull($requirement->completed_at);
        $this->assertSame($activity_at, $requirement->activity_at->toJSON());
    }

    public function test_draft_can_be_removed_after_criteria_are_completed(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $fixture['requirement']->update(['is_draft' => true]);
        $fixture['criterion']->update(['is_complete' => true]);

        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/draft', ['is_draft' => false])
            ->assertOk()->assertJsonPath('data.is_draft', false);
    }

    public function test_requirements_without_criteria_can_be_drafts(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $fixture['criterion']->delete();

        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/draft', ['is_draft' => true])
            ->assertOk()->assertJsonPath('data.is_draft', true);
    }

    public function test_draft_requires_a_boolean_and_write_access(): void
    {
        $fixture = $this->createProjectFixture();
        $endpoint = '/api/requirements/' . $fixture['requirement']->sqid . '/draft';
        $this->actingAsAccount($fixture['account']);

        foreach ([[], ['is_draft' => null], ['is_draft' => 'draft']] as $payload) {
            $this->postJson($endpoint, $payload)->assertUnprocessable()->assertJsonValidationErrors('is_draft');
        }

        $viewer = Account::factory()->create();
        $this->attachCollaboration($viewer, $fixture['project'], Role::REVIEWER);
        $this->actingAsAccount($viewer);
        $this->postJson($endpoint, ['is_draft' => true])->assertForbidden();

        $this->actingAsAccount();
        $this->postJson($endpoint, ['is_draft' => true])->assertNotFound();
        $this->actingAsAccount($fixture['account']);
        $this->assertFalse($fixture['requirement']->fresh()->is_draft);
    }
}
