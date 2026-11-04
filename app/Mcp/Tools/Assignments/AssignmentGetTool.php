<?php

namespace App\Mcp\Tools\Assignments;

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
#[Name('assignment-get')]
#[Description(
    'Returns one link between a product user role and a requirement, including actor_id and requirement_id. '
    . 'This is not assignment of implementation work to a collaborator or account. '
    . 'Use actor-get to inspect the role and fetch the parent requirement before acting with requirement-get. '
    . 'Do not implement work for a draft parent requirement; consult the full specification for its blockers and unknowns. '
    . 'Use assignment-get-history to inspect revisions. '
    . 'IDs are opaque tool inputs. '
    . 'This tool is read-only; it cannot alter the specification, feedback or history.',
)]
class AssignmentGetTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
        ]);

        $assignment = (new Assignment())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$assignment || !$request->user()->can('view', $assignment)) {
            return Response::error('This assignment cannot be found.');
        }

        return Response::structured($assignment->toObfuscatedArray());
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
                ->description('The opaque assignment ID from a specification read, create or changes tool.')
                ->required(),


        ];
    }
}
