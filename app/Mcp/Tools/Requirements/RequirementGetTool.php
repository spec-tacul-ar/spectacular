<?php

namespace App\Mcp\Tools\Requirements;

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
#[Name('requirement-get')]
#[Description(
    'Returns one requirement with its action phrase, generated title, description, source, permanent reference, draft status, blocker, activity timestamp and verification flag. '
    . 'Inspect the current requirement before editing, implementing or reporting progress. '
    . 'Draft requirements and their criteria must not be implemented. '
    . 'Use project-get for complete context, including assignments, criteria and unresolved unknowns. '
    . 'Description fields are returned as stored HTML; write tools accept HTML. '
    . 'Use requirement-get-history to inspect revisions. '
    . 'IDs are opaque tool inputs. '
    . 'This tool is read-only; it cannot alter the specification or history.',
)]
class RequirementGetTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
        ]);

        $requirement = (new Requirement())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$requirement || !$request->user()->can('view', $requirement)) {
            return Response::error('This requirement cannot be found.');
        }

        return Response::structured([
            ...$requirement->toObfuscatedArray(),
            'state' => $requirement->state->value,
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
                ->description('The opaque requirement ID from a specification read, create or changes tool.')
                ->required(),


        ];
    }
}
