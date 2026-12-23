<?php

namespace App\Mcp\Tools\Projects;

use App\Actions\Projects\GetChanges;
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
#[Name('project-get-changes')]
#[Description(
    'Returns changes to a specification after a generated_at checkpoint. Use it to refresh previously fetched context. '
    . 'If the checkpoint predates available history, fetch the full specification with project-get. '
    . 'Existing entities contain only fields changed since that time, new entities are returned in full, and deleted entities contain deleted_at. '
    . 'When a parent is deleted, discard its cached descendants even if they have no individual deletion records in the delta. Feature deletion removes its requirements and their assignments, criteria and unknowns; requirement deletion removes those child items; actor deletion removes its assignments. '
    . 'Changes to draft requirements and their child items are included, but remain non-actionable. Treat the result as a delta, not a complete specification. '
    . 'Before acting on a criterion, assignment, or unknown in the result, fetch or consult its parent requirement and re-check draft status, blockers, and unknowns.',
)]
class ProjectGetChangesTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        // TODO Explicit error messages for AI
        $validated = $request->validate([
            'id' => ['required', 'string'],
            'since' => ['required', 'date', 'before_or_equal:now'],
        ]);

        $project = (new Project())->resolveRouteBinding($validated['id']);

        if (!$project || !$request->user()->can('collaborate', $project)) {
            return Response::error('Project not found.');
        }

        $changes = GetChanges::run($project, $validated['since']);

        if (!$changes) {
            return Response::text('The project has no changes since the provided timestamp.');
        }

        $changes['project'] ??= ['id' => $project->sqid];

        return Response::structured($changes);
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
                ->description('The specification ID returned by project-list or project-get.')
                ->required(),

            'since' => $schema->string()
                ->description('An ISO 8601 timestamp. Prefer the latest generated_at value returned by project-list or project-get so no changes are missed.')
                ->required(),

        ];
    }
}
