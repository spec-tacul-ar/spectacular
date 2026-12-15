<?php

namespace App\Mcp\Tools\Criteria;

use App\Models\Criterion;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('criterion-get')]
#[Description(
    'Returns one acceptance condition, including its name, readiness flag (is_complete) and parent requirement ID. '
    . 'Criterion readiness does not establish requirement verification. '
    . 'Fetch the parent requirement before acting with requirement-get; do not implement criteria under draft requirements. '
    . 'Consult the full specification for blockers, unresolved unknowns and product acceptance criteria. '
    . 'Use criterion-get-history to inspect revisions. '
    . 'IDs are opaque tool inputs. '
    . 'This tool is read-only; it cannot alter the specification or history.',
)]
class CriterionGetTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
        ]);

        $criterion = (new Criterion())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$criterion || !$request->user()->can('view', $criterion)) {
            return Response::error('This criterion cannot be found.');
        }

        return Response::structured($criterion->toObfuscatedArray());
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
                ->description('The opaque criterion ID from a specification read, create or changes tool.')
                ->required(),


        ];
    }
}
