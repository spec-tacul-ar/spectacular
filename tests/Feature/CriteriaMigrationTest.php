<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CriteriaMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_tasks_are_preserved_as_localized_html_and_criteria_start_empty(): void
    {
        Schema::drop('criteria');
        (require database_path('migrations/0001_01_01_000006_create_tasks_table.php'))->up();

        $project = Project::factory()->create(['locale' => 'de']);
        $feature = Feature::factory()->for($project)->create();
        $requirement = Requirement::factory()->for($feature)->create(['description' => '<p>Original</p>']);
        $empty = Requirement::factory()->for($feature)->create(['description' => null]);
        $untouched = Requirement::factory()->for($feature)->create(['description' => '<p>Unchanged</p>']);
        $long = Requirement::factory()->for($feature)->create(['description' => '<p>' . str_repeat('a', 9990) . '</p>']);

        $insertTask = function (Requirement $parent, string $name, ?int $weight, bool $complete = false, bool $deleted = false): void {
            DB::table('tasks')->insert([
                'requirement_id' => $parent->id,
                'name' => $name,
                'weight' => $weight,
                'is_complete' => $complete,
                'uuid' => (string) Str::uuid(),
                'deleted_at' => $deleted ? now() : null,
            ]);
        };

        $insertTask($requirement, 'Second <script>', 2, true);
        $insertTask($requirement, 'First & safe', 1);
        $insertTask($requirement, 'Deleted', 0, false, true);
        $insertTask($empty, 'Only task', null);
        $insertTask($long, 'Preserved', null);

        (require database_path('migrations/2026_11_03_000001_replace_tasks_with_criteria.php'))->up();

        $this->assertSame('<p>Original</p><h5>Aufgaben</h5><ul><li>First &amp; safe</li><li>Second &lt;script&gt; [Abgeschlossen]</li></ul>', $requirement->fresh()->description);
        $this->assertSame('<h5>Aufgaben</h5><ul><li>Only task</li></ul>', $empty->fresh()->description);
        $this->assertSame('<p>Unchanged</p>', $untouched->fresh()->description);
        $this->assertSame('<p>' . str_repeat('a', 9990) . '</p><h5>Aufgaben</h5><ul><li>Preserved</li></ul>', $long->fresh()->description);
        $this->assertGreaterThan(10000, Str::length($long->fresh()->description));
        $this->assertFalse(Schema::hasTable('tasks'));
        $this->assertSame(0, DB::table('criteria')->count());
    }
}
