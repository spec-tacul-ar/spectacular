<?php

namespace Database\Seeders;

use App\Actions\Projects\DemoProject;
use App\Actions\Requirements\MarkRequirementVerified;
use App\Events\ProjectItemDeleted;
use App\Events\ProjectItemSaved;
use App\Models\Account;
use App\Models\Criterion;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\Revision;
use App\Models\Unknown;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

class RevisionSeeder extends Seeder
{
    public function run(): void
    {
        $clock = Carbon::getTestNow();
        $owner = Account::where('email', 'user@example.com')->first()
            ?? Account::factory()->create(['email' => 'user@example.com']);

        try {
            fake()->seed(1427);
            $project = Event::fakeFor(fn() => $this->createProject($owner), [
                ProjectItemSaved::class,
                ProjectItemDeleted::class,
            ]);
        } finally {
            Carbon::setTestNow($clock);
            fake()->seed();
        }

        $count = Revision::where('project_id', $project->id)->whereNotNull('data')->count();
        $this->command?->info("{$project->name} ({$project->sqid}) has {$count} revision payloads.");
    }

    private function createProject(Account $owner): Project
    {
        $start = now()->subWeeks(24)->startOfWeek()->addHours(9);
        Carbon::setTestNow($start);
        $project = DemoProject::run($owner);
        $project->update(['name' => 'Lucia’s Restaurant — Revision sample']);
        $features = $project->features;
        $actors = $project->actors;

        for ($week = 0; $week < 24; $week++) {
            $monday = $start->copy()->addWeeks($week);
            Carbon::setTestNow($monday);
            $project->update(['description' => $this->description()]);
            $feature = $features[$week % $features->count()];
            $actor = $actors[$week % $actors->count()];
            $actor->update(['summary' => fake()->paragraph()]);
            $feature->update(['description' => $this->description()]);

            for ($day = 0; $day < 5; $day++) {
                Carbon::setTestNow($monday->copy()->addDays($day)->addMinutes(fake()->numberBetween(1, 90)));
                $requirement = Requirement::factory()->for($feature)->create([
                    'description' => $this->description(),
                    'is_draft' => true,
                    'weight' => $feature->requirements()->count(),
                ]);
                $assignment = $requirement->assignments()->create(['actor_id' => $actor->id]);
                $unknown = Unknown::factory()->for($requirement)->create();
                $criteria = Criterion::factory()->for($requirement)->count(fake()->numberBetween(2, 5))
                    ->create(['is_complete' => false]);

                Carbon::setTestNow(now()->addMinutes(fake()->numberBetween(15, 75)));
                $unknown->update(['name' => rtrim(fake()->sentence(), '.') . '?']);
                $requirement->refresh()->update([
                    'description' => $this->description(),
                    'source' => fake()->sentence(),
                ]);

                Carbon::setTestNow(now()->addHours(2));
                $unknown->delete();
                $requirement->refresh()->update(['is_draft' => false, 'blocked_reason' => null]);
                if ($day === 0) {
                    $assignment->update(['actor_id' => $actors[($week + 1) % $actors->count()]->id]);
                }

                foreach ($criteria as $criterion) {
                    Carbon::setTestNow(now()->addMinutes(fake()->numberBetween(5, 35)));
                    $criterion->update(['is_complete' => true]);
                }

                Carbon::setTestNow(now()->addMinutes(30));
                MarkRequirementVerified::run($requirement->refresh());
                if ($day === 4) {
                    $criteria->first()->update(['name' => fake()->sentence(), 'is_complete' => false]);
                }
            }

            Carbon::setTestNow($monday->copy()->addDays(5));
            foreach (fake()->randomElements($project->requirements()->get(), 4) as $requirement) {
                $requirement->update(fake()->randomElement([
                    ['name' => lcfirst(fake()->sentence())],
                    ['weight' => fake()->numberBetween(0, 20)],
                    ['description' => $this->description()],
                    ['blocked_reason' => fake()->sentence()],
                ]));
            }
        }

        return $project;
    }

    private function description(): string
    {
        if (fake()->boolean(25)) {
            return '<p>' . e(fake()->realText(fake()->numberBetween(200, 2000))) . '</p>';
        }

        $paragraphs = fake()->paragraphs(fake()->numberBetween(1, 6));
        $html = '<p>' . implode('</p><p>', $paragraphs) . '</p>';

        if (fake()->boolean()) {
            $html .= '<ul><li><p>' . implode('</p></li><li><p>', fake()->sentences(3)) . '</p></li></ul>';
        }

        return $html;
    }
}
