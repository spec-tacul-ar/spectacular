<?php

namespace App\Mcp\Tools\Projects;

use App\Http\Resources\RevisionResource;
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
#[Name('project-get-history')]
#[Description('Returns project revisions, optionally restricted to entries strictly after an ISO 8601 timestamp. History entries contain previous field values, timestamp, author account and AI flag. Use project-list-accounts to attribute authors. This tool is read-only.')]
class ProjectGetHistoryTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
            'since' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $project = (new Project())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$project || !$request->user()->can('collaborate', $project)) {
            return Response::error('This project cannot be found.');
        }

        $history = $project->getHistory($validated['since'] ?? null);

        return Response::structured([
            'id' => $project->sqid,
            'history' => RevisionResource::collection($history),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The opaque project ID.')->required(),
            'since' => $schema->string()->description('Optional ISO 8601 timestamp, no later than now; return revisions strictly after this time.')->nullable(),
        ];
    }
}
