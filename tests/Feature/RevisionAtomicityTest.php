<?php

namespace Tests\Feature;

use App\Models\Revision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\Concerns\BuildsApiFixtures;
use Tests\TestCase;

class RevisionAtomicityTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_failed_actor_revision_returns_500_without_creating_an_actor(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $this->failRevision('actor');

        $this->postJson('/api/actors', [
            'project_id' => $fixture['project']->sqid,
            'name' => 'Editor',
        ])->assertInternalServerError();

        Exceptions::assertReported(RuntimeException::class);
        $this->assertDatabaseCount('actors', 1);
    }

    public function test_failed_verification_revision_returns_500_and_rolls_back_the_entire_toggle(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $criterion = $fixture['criterion'];
        $requirement = $fixture['requirement'];
        $requirement->update(['blocked_reason' => null]);
        $criterion->update(['is_complete' => true]);
        $requirement->markVerified();
        $revision_count = Revision::count();
        $read_at = $fixture['participant']->fresh()->read_at;
        $this->travel(1)->minute();

        $this->failRevision('requirement');
        $this->postJson('/api/criteria/' . $criterion->sqid . '/toggle', ['is_complete' => false])
            ->assertInternalServerError();

        Exceptions::assertReported(RuntimeException::class);
        $this->assertTrue($criterion->fresh()->is_complete);
        $this->assertTrue($requirement->fresh()->is_verified);
        $this->assertDatabaseCount('revisions', $revision_count);
        $this->assertEquals($read_at, $fixture['participant']->fresh()->read_at);
    }

    public function test_failed_child_revision_returns_500_and_rolls_back_requirement_creation_and_reference(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $project = $fixture['project']->fresh();
        $revision_count = Revision::count();

        $this->failRevision('criterion');
        $this->postJson('/api/requirements', [
            'feature_id' => $fixture['feature']->sqid,
            'name' => 'New requirement',
            'actor_ids' => [$fixture['projectActor']->sqid],
            'criteria' => [['name' => 'New criterion']],
        ])->assertInternalServerError();

        Exceptions::assertReported(RuntimeException::class);
        $this->assertDatabaseCount('requirements', 1);
        $this->assertDatabaseCount('assignments', 1);
        $this->assertDatabaseCount('criteria', 1);
        $this->assertDatabaseCount('revisions', $revision_count);
        $this->assertSame($project->next_requirement_reference, $project->fresh()->next_requirement_reference);
    }

    public function test_failed_feature_revision_returns_500_and_rolls_back_project_creation(): void
    {
        $this->actingAsAccount();
        $this->failRevision('feature');

        $this->postJson('/api/projects', [
            'name' => 'Roadmap',
            'actors' => ['Reader'],
            'features' => ['Search'],
        ])->assertInternalServerError();

        Exceptions::assertReported(RuntimeException::class);
        $this->assertDatabaseCount('projects', 0);
        $this->assertDatabaseCount('actors', 0);
        $this->assertDatabaseCount('features', 0);
        $this->assertDatabaseCount('revisions', 0);
    }

    public function test_failed_feature_revision_returns_500_and_rolls_back_cascading_deletes(): void
    {
        $fixture = $this->createProjectFixture();
        $this->actingAsAccount($fixture['account']);
        $revision_count = Revision::count();
        $this->failRevision('feature');

        $this->postJson('/api/features/' . $fixture['feature']->sqid . '/delete')->assertInternalServerError();

        Exceptions::assertReported(RuntimeException::class);
        foreach (['feature', 'requirement', 'assignment', 'criterion', 'unknown'] as $key) {
            $this->assertNotSoftDeleted($fixture[$key]);
        }
        $this->assertDatabaseCount('revisions', $revision_count);
    }

    private function failRevision(string $type): void
    {
        Exceptions::fake();
        Revision::creating(function (Revision $revision) use ($type): void {
            if ($revision->revisionable_type === $type) {
                throw new RuntimeException('Failed to write revision.');
            }
        });
    }
}
