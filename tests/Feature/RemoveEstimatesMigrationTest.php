<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RemoveEstimatesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_estimates_are_appended_to_names_before_the_column_is_removed(): void
    {
        $migration = require database_path('migrations/2026_06_03_000001_remove_estimates_from_projects_and_tasks.php');
        $taskMigration = require database_path('migrations/0001_01_01_000006_create_tasks_table.php');
        $taskMigration->up();
        Schema::table('tasks', fn($table) => $table->dropColumn('estimate'));
        $migration->down();

        $requirement = Requirement::factory()
            ->for(Feature::factory()->for(Project::factory()))
            ->create();

        $estimatedTask = DB::table('tasks')->insertGetId([
            'requirement_id' => $requirement->id,
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Review implementation',
            'estimate' => 15,
        ]);
        $singularTask = DB::table('tasks')->insertGetId([
            'requirement_id' => $requirement->id,
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => str_repeat('A', 250),
            'estimate' => 4,
        ]);
        $unestimatedTask = DB::table('tasks')->insertGetId([
            'requirement_id' => $requirement->id,
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'No estimate',
        ]);

        $migration->up();

        $singularName = DB::table('tasks')->where('id', $singularTask)->value('name');

        $this->assertFalse(Schema::hasColumn('tasks', 'estimate'));
        $this->assertFalse(Schema::hasColumn('projects', 'hide_estimates'));
        $this->assertDatabaseHas('tasks', [
            'id' => $estimatedTask,
            'name' => 'Review implementation (Estimate: 3.75 hours)',
        ]);
        $this->assertSame('No estimate', DB::table('tasks')->where('id', $unestimatedTask)->value('name'));
        $this->assertSame(250, mb_strlen($singularName));
        $this->assertStringEndsWith(' (Estimate: 1 hour)', $singularName);
    }
}
