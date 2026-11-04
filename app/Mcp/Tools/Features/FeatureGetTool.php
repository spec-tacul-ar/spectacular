<?php

namespace App\Mcp\Tools\Features;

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
#[Name('feature-get')]
#[Description(
    'Returns one capability group, including its name, description and specification ID. '
    . 'Use it to inspect context and boundaries for a changed feature; use project-get for its requirements and the full product context. '
    . 'Description fields are returned as stored HTML; write tools accept HTML. '
    . 'Use feature-get-history to inspect revisions. '
    . 'IDs are opaque tool inputs. '
    . 'This tool is read-only; it cannot alter the specification, feedback or history.',
)]
class FeatureGetTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
        ]);

        $feature = (new Feature())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$feature || !$request->user()->can('view', $feature)) {
            return Response::error('This feature cannot be found.');
        }

        return Response::structured($feature->toObfuscatedArray());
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
                ->description('The opaque feature ID from a specification read, create or changes tool.')
                ->required(),


        ];
    }
}
