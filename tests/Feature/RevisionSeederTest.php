<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Revision;
use Database\Seeders\RevisionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RevisionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_produces_months_of_history_for_every_item_type(): void
    {
        $this->freezeSecond();
        $now = now();
        $this->seed(RevisionSeeder::class);

        $this->assertTrue(now()->equalTo($now));
        $project = Project::sole();
        $revisions = Revision::where('project_id', $project->id)->whereNotNull('data')->get();

        $this->assertGreaterThanOrEqual(1000, $revisions->count());
        $this->assertGreaterThan(150, $revisions->min('timestamp')->diffInDays($revisions->max('timestamp')));
        $this->assertTrue($revisions->max('timestamp')->isBefore($now));
        $this->assertEqualsCanonicalizing(
            ['actor', 'assignment', 'criterion', 'feature', 'project', 'requirement', 'unknown'],
            $revisions->pluck('revisionable_type')->unique()->values()->all(),
        );

        $project_edits = $revisions->where('revisionable_type', 'project')
            ->filter(fn(Revision $revision) => array_key_exists('description', $revision->data));
        $this->assertCount(24, $project_edits->pluck('timestamp')->unique());

        $payloads = $revisions->pluck('data');
        $this->assertTrue($payloads->contains(fn(array $data) => strlen($data['description'] ?? '') > 1000));
        $this->assertTrue($payloads->contains(['deleted_at' => null]));

        $fields = $payloads->flatMap(fn(array $data) => array_keys($data));
        foreach (['description', 'deleted_at', 'is_verified', 'is_complete', 'weight'] as $field) {
            $this->assertContains($field, $fields);
        }
    }
}
