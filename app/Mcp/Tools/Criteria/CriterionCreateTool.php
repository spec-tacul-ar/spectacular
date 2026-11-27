<?php

namespace App\Mcp\Tools\Criteria;

use App\Actions\Criteria\CreateCriterion;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
#[Name('criterion-create')]
#[Description(
    'Creates an acceptance condition under a requirement and appends it to criteria display order. '
    . 'Read the parent requirement, including its draft status, blockers and unknowns, before planning implementation. '
    . 'Describe an observable outcome such as Orders include a table number rather than an implementation step. '
    . 'Criteria under drafts are tentative and must not be implemented. '
    . 'is_complete tracks whether this condition is met and never completes the requirement. '
    . 'Changes can invalidate parent completion. '
    . 'Only owners/editors may write to active specifications. '
    . 'Writes append revisions and cannot change comments, feedback, accounts, collaborators, timestamps or history.',
)]
class CriterionCreateTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $request->merge([
            'requirement_id' => $request->decodeSqid('requirement_id'),
        ]);

        $action = new CreateCriterion();
        $validated = $request->validate($action->rules());
        $criterion = $action->handle($validated);

        return Response::structured(['success' => true, 'id' => $criterion->sqid]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'requirement_id' => $schema->string()->description('Opaque ID of the parent requirement from a read tool; it must be in an active specification you can edit.')->required(),
            'name' => $schema->string()->description('An observable acceptance condition, e.g. Orders include a table number; up to 250 characters. Avoid implementation instructions.')->required(),
            'is_complete' => $schema->boolean()->description('True only after this acceptance condition is verified; false reopens it. Defaults to false. Criterion completion never completes the parent requirement; use requirement-set-completion for verified requirement completion.'),
        ];
    }
}
