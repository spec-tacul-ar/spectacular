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
#[Name('project-get-details')]
#[Description(
    'Returns focused project-level context and metadata, including the name, description and language. '
    . 'This complements project-get, which returns the complete specification with actors, features, requirements and their child items. '
    . 'Use project-get before planning or implementation; use this tool for focused inspection of changed project fields. '
    . 'Description fields are returned as stored HTML; write tools accept HTML. '
    . 'Use project-get-history to inspect revisions. '
    . 'IDs are opaque tool inputs. '
    . 'This tool is read-only; it cannot alter the specification or history.',
)]
class ProjectGetDetailsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
        ]);

        $project = (new Project())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$project || !$request->user()->can('view', $project)) {
            return Response::error('This project cannot be found.');
        }

        return Response::structured([
            ...$project->toObfuscatedArray(),
            'activity_at' => $project->activity_at,
            'slug' => $project->slug?->name,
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
                ->description('The opaque project ID from a specification read, create or changes tool.')
                ->required(),


        ];
    }
}
