<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Actor;
use App\Models\Invitation;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class ValidationRulesTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_project_names_must_contain_at_least_one_letter(): void
    {
        $this->actingAsAccount();

        $this->postJson('/api/projects', [
            'name' => '12345',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_invitations_reject_duplicate_existing_member_and_own_email_addresses(): void
    {
        $project = Project::factory()->create();
        $owner = Account::factory()->create(['email' => 'owner@example.test']);
        $member = Account::factory()->create(['email' => 'member@example.test']);

        $this->attachCollaboration($owner, $project, Role::OWNER);
        $this->attachCollaboration($member, $project, Role::REVIEWER);

        Invitation::factory()
            ->for($owner, 'account')
            ->for($project)
            ->create(['email' => 'pending@example.test']);

        $this->actingAsAccount($owner);

        $basePayload = [
            'project_id' => $project->sqid,
            'role' => Role::REVIEWER->value,
        ];

        $this->postJson('/api/invitations', $basePayload + ['email' => 'pending@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/invitations', $basePayload + ['email' => 'member@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/invitations', $basePayload + ['email' => 'owner@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_invitations_reject_email_addresses_without_a_domain_suffix(): void
    {
        $fixture = $this->createProjectFixture(Role::OWNER);
        $this->actingAsAccount($fixture['account']);

        $this->postJson('/api/invitations', [
            'project_id' => $fixture['project']->sqid,
            'email' => 'invitee@spectacular',
            'role' => Role::REVIEWER->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_requirement_actor_ids_must_belong_to_the_same_project_feature_relation(): void
    {
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $foreignActor = Actor::factory()->for(Project::factory())->create();

        $this->actingAsAccount($fixture['account']);

        $this->postJson('/api/requirements', [
            'actor_ids' => [$foreignActor->sqid],
            'feature_id' => $fixture['feature']->sqid,
            'name' => 'cross project actor',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('actor_ids.0');
    }

    public function test_malformed_ids_are_reported_as_validation_errors(): void
    {
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $this->actingAsAccount($fixture['account']);

        $this->postJson('/api/features', [
            'name' => 'Malformed feature',
            'project_id' => 'not-an-id',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_id');

        $this->postJson('/api/requirements', [
            'actor_ids' => ['not-an-id'],
            'feature_id' => $fixture['feature']->sqid,
            'name' => 'Malformed actor assignment',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('actor_ids.0');
    }

    public function test_project_import_requires_requirement_collections_to_be_arrays(): void
    {
        try {
            Project::import([
                'name' => 'Imported Project',
                'description' => null,
                'actors' => [
                    [
                        'id' => 1,
                        'name' => 'Operators',
                        'summary' => null,
                        'weight' => null,
                    ],
                ],
                'features' => [
                    [
                        'name' => 'Feature',
                        'description' => null,
                        'weight' => null,
                        'requirements' => [
                            [
                                'name' => 'Requirement',
                                'description' => null,
                                'blocked_reason' => null,
                                'source' => null,
                                'reference' => null,
                                'weight' => null,
                                'criteria' => null,
                                'unknowns' => null,
                                'actor_ids' => null,
                            ],
                        ],
                    ],
                ],
            ]);

            $this->fail('Expected import validation to reject null requirement collections.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('features.0.requirements.0.criteria', $exception->errors());
            $this->assertArrayHasKey('features.0.requirements.0.unknowns', $exception->errors());
            $this->assertArrayHasKey('features.0.requirements.0.actor_ids', $exception->errors());
        }
    }
    public function test_oversized_migrated_description_is_readable_and_must_be_shortened_before_saving(): void
    {
        $fixture = $this->createProjectFixture(Role::EDITOR);
        $description = '<p>' . str_repeat('x', 10001) . '</p>';
        $fixture['requirement']->update(['description' => $description]);
        $this->actingAsAccount($fixture['account']);

        $this->getJson('/api/requirements/' . $fixture['requirement']->sqid)
            ->assertOk()->assertJsonPath('data.description', $description);

        $payload = [
            'name' => $fixture['requirement']->name,
            'description' => $description,
            'blocked_reason' => null,
            'source' => null,
            'actor_ids' => [],
            'criteria' => [],
            'unknowns' => [],
        ];
        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->assertSame($description, $fixture['requirement']->fresh()->description);

        $payload['description'] = '<p>Shortened description</p>';
        $this->postJson('/api/requirements/' . $fixture['requirement']->sqid . '/edit', $payload)
            ->assertOk()->assertJsonPath('data.description', $payload['description']);
    }

}
