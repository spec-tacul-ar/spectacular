<?php

namespace App\Mcp\Tools\Actors;

use App\Models\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('actor-get')]
#[Description(
    'Returns one product user role, including its name, plain-text summary and specification ID. '
    . 'Roles such as Waiters or Managers describe product users, not accounts or project collaborators. '
    . 'Use this for focused inspection of a role mentioned in a delta; use project-get for the full specification and its requirement assignments. '
    . 'Use actor-get-history to inspect revisions. '
    . 'IDs are opaque tool inputs. '
    . 'This tool is read-only; it cannot alter the specification, feedback or history.',
)]
class ActorGetTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
        ]);

        $actor = (new Actor())->resolveSoftDeletableRouteBinding($validated['id']);

        if (!$actor || !$request->user()->can('view', $actor)) {
            return Response::error('This actor cannot be found.');
        }

        return Response::structured($actor->toObfuscatedArray());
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
                ->description('The opaque actor ID from a specification read, create or changes tool.')
                ->required(),


        ];
    }
}
