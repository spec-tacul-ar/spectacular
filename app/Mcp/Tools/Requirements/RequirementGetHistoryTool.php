<?php

namespace App\Mcp\Tools\Requirements;

use App\Http\Resources\RevisionResource;
use App\Models\Requirement;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('requirement-get-history')]
#[Description('Returns requirement revisions, optionally restricted to entries strictly after an ISO 8601 timestamp. History entries contain previous field values, timestamp, author account and AI flag. Use project-list-accounts to attribute authors. This tool is read-only.')]
class RequirementGetHistoryTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
            'since' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $requirement = (new Requirement())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$requirement || !$request->user()->can('collaborate', $requirement)) {
            return Response::error('This requirement cannot be found.');
        }

        $history = $requirement->getHistory($validated['since'] ?? null);

        return Response::structured([
            'id' => $requirement->sqid,
            'history' => RevisionResource::collection($history),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The opaque requirement ID.')->required(),
            'since' => $schema->string()->description('Optional ISO 8601 timestamp, no later than now; return revisions strictly after this time.')->nullable(),
        ];
    }
}
