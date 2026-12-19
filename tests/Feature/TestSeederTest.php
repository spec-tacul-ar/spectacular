<?php

namespace Tests\Feature;

use App\Models\Project;
use Database\Seeders\TestSeeder;
use Faker\Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_varied_requirement_data(): void
    {
        resolve(Generator::class)->seed(1234);
        $this->seed(TestSeeder::class);

        $project = Project::query()->where('name', 'My Project')->firstOrFail();

        $this->assertTrue($project->criteria()->where('is_complete', true)->exists());
        $this->assertTrue($project->criteria()->where('is_complete', false)->exists());

        $featureRequirementCounts = $project->features()
            ->withCount('requirements')
            ->pluck('requirements_count');
        $requirements = $project->requirements()
            ->withCount(['assignments', 'criteria', 'unknowns'])
            ->get();

        $this->assertGreaterThan(1, $featureRequirementCounts->unique()->count());
        $this->assertGreaterThan(1, $requirements->pluck('assignments_count')->unique()->count());
        $this->assertGreaterThan(1, $requirements->pluck('criteria_count')->unique()->count());
        $this->assertGreaterThan(1, $requirements->pluck('unknowns_count')->unique()->count());

        $follower_project = Project::query()->where('name', 'Follower Project')->firstOrFail();

        $this->assertSame('follower-project', $follower_project->slug->name);
        $this->assertTrue($follower_project->followers()->where('email', 'user@example.com')->exists());

        $public_project = Project::query()->where('name', 'Public Project')->firstOrFail();

        $this->assertSame('public-project', $public_project->slug->name);
        $this->assertFalse($public_project->followers()->where('email', 'user@example.com')->exists());
    }
}
