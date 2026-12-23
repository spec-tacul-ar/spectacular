<?php

namespace App\Mcp\Tools\Projects;

use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('project-get')]
#[Description(
    'Returns the complete current specification: project context, actors, features, requirements, assignments, criteria, blockers, and unknowns. '
    . 'Read it before planning or implementation. A requirement is actionable only when is_draft is false. Draft requirements and their criteria are tentative, may change, and only hint at future direction; do not work on them. '
    . 'Surface relevant blocked_reason and unknowns instead of guessing, and retain generated_at as the checkpoint for project-get-changes.',
)]
class ProjectGetTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $generated_at = now()->toISOString();

        // TODO Explicit error messages for AI
        $validated = $request->validate([
            'id' => ['required', 'string'],
        ]);

        $project = (new Project())->resolveRouteBinding($validated['id']);

        if (!$project || !$request->user()->can('view', $project)) {
            return Response::error('Project not found.');
        }

        $project->load([
            'actors',
            'features',
            'features.requirements',
            'features.requirements.assignments.actor',
            'features.requirements.criteria',
            'features.requirements.unknowns',
        ]);

        return Response::structured([
            'id' => $project->sqid,
            'name' => $project->name,
            'locale' => $project->locale,
            'description' => $project->description,
            'actors' => $project->actors->map(fn($actor) => [
                'id' => $actor->sqid,
                'name' => $actor->name,
                'summary' => $actor->summary,
            ]),
            'features' => $project->features->map(fn($feature) => [
                'id' => $feature->sqid,
                'name' => $feature->name,
                'description' => $feature->description,
                'requirements' => $feature->requirements->map(fn($requirement) => [
                    'id' => $requirement->sqid,
                    'name' => $requirement->name,
                    'title' => $requirement->title,
                    'description' => $requirement->description,
                    'blocked_reason' => $requirement->blocked_reason,
                    'updated_at' => $requirement->updated_at,
                    'is_verified' => $requirement->is_verified,
                    'is_draft' => $requirement->is_draft,
                    'state' => $requirement->state->value,
                    'reference' => $requirement->reference,
                    'source' => $requirement->source,
                    'assignments' => $requirement->assignments->map(fn($assignment) => [
                        'id' => $assignment->sqid,
                        'actor_id' => $assignment->actor_sqid,
                    ]),
                    'criteria' => $requirement->criteria->map(fn($criterion) => [
                        'id' => $criterion->sqid,
                        'name' => $criterion->name,
                        'is_complete' => $criterion->is_complete,
                    ]),
                    'unknowns' => $requirement->unknowns->map(fn($unknown) => [
                        'id' => $unknown->sqid,
                        'name' => $unknown->name,
                    ]),
                ]),
            ]),
            'created_at' => $project->created_at,
            'updated_at' => $project->updated_at,
            'history_starts_at' => $project->history_starts_at,
            'generated_at' => $generated_at,
        ]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()
                ->description('The specification ID returned by project-list.')
                ->required(),
        ];
    }
}
