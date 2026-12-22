<?php

namespace App\Mcp\Tools\Assignments;

use App\Http\Resources\RevisionResource;
use App\Models\Assignment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('assignment-get-history')]
#[Description('Returns assignment revisions, optionally restricted to entries strictly after an ISO 8601 timestamp. History entries contain previous field values, timestamp, author account and AI flag. Use project-list-accounts to attribute authors. This tool is read-only.')]
class AssignmentGetHistoryTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
            'since' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $assignment = (new Assignment())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$assignment || !$request->user()->can('collaborate', $assignment)) {
            return Response::error('This assignment cannot be found.');
        }

        $history = $assignment->getHistory($validated['since'] ?? null);

        return Response::structured([
            'id' => $assignment->sqid,
            'history' => RevisionResource::collection($history),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The opaque assignment ID.')->required(),
            'since' => $schema->string()->description('Optional ISO 8601 timestamp, no later than now; return revisions strictly after this time.')->nullable(),
        ];
    }
}
