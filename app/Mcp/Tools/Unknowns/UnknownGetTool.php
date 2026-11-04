<?php

namespace App\Mcp\Tools\Unknowns;

use App\Models\Unknown;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('unknown-get')]
#[Description(
    'Returns one unresolved product question, including its wording and parent requirement ID. '
    . 'Fetch the parent requirement before acting with requirement-get and consult the full specification for the relevant product context. '
    . 'Do not invent an answer or implement work under a draft parent. '
    . 'Once the user or established evidence provides an answer, unknown-resolve appends that clarification and removes the question. '
    . 'Use unknown-get-history to inspect revisions. '
    . 'IDs are opaque tool inputs. '
    . 'This tool is read-only; it cannot alter the specification, feedback or history.',
)]
class UnknownGetTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
        ]);

        $unknown = (new Unknown())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$unknown || !$request->user()->can('view', $unknown)) {
            return Response::error('This unknown cannot be found.');
        }

        return Response::structured($unknown->toObfuscatedArray());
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
                ->description('The opaque unknown ID from a specification read, create or changes tool.')
                ->required(),


        ];
    }
}
