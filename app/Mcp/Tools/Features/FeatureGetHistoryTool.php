<?php

namespace App\Mcp\Tools\Features;

use App\Http\Resources\RevisionResource;
use App\Models\Feature;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('feature-get-history')]
#[Description('Returns feature revisions, optionally restricted to entries strictly after an ISO 8601 timestamp. History entries contain previous field values, timestamp, author account and AI flag. Use project-list-accounts to attribute authors. This tool is read-only.')]
class FeatureGetHistoryTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
            'since' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $feature = (new Feature())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$feature || !$request->user()->can('collaborate', $feature)) {
            return Response::error('This feature cannot be found.');
        }

        $history = $feature->getHistory($validated['since'] ?? null);

        return Response::structured([
            'id' => $feature->sqid,
            'history' => RevisionResource::collection($history),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The opaque feature ID.')->required(),
            'since' => $schema->string()->description('Optional ISO 8601 timestamp, no later than now; return revisions strictly after this time.')->nullable(),
        ];
    }
}
