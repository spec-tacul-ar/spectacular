<?php

namespace App\Mcp\Tools\Criteria;

use App\Actions\Criteria\EditCriterion;
use App\Models\Criterion;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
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
#[Name('criterion-edit')]
#[Description(
    'Edits an acceptance condition or its readiness flag. '
    . 'Read its parent requirement before implementing or reporting completion; draft requirements and their criteria must not be implemented. '
    . 'To mark a criterion ready, set is_complete to true. To mark it not ready, set is_complete to false. '
    . 'Editing a criterion can invalidate requirement verification. '
    . 'Use criterion-move to change its requirement and criterion-reorder for display order. '
    . 'Omitted fields stay unchanged; null clears nullable fields. '
    . 'Only owners/editors may write to active specifications. '
    . 'Writes append revisions and cannot change accounts, collaborators, timestamps or history.',
)]
class CriterionEditTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $criterion = Criterion::find($request->decodeSqid('id'));

        if (!$criterion || !$request->user()->can('update', $criterion)) {
            throw ValidationException::withMessages(['id' => 'Item not found or cannot be edited.']);
        }

        $action = new EditCriterion();
        $validated = $request->validate($action->rules());

        $action->handle($criterion, $validated);

        return Response::structured(['success' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('Opaque ID of the current criterion from a read tool.')->required(),
            'name' => $schema->string()->description('An observable acceptance condition, e.g. Orders include a table number; up to 250 characters. Avoid implementation instructions.'),
            'is_complete' => $schema->boolean()->description('True for ready, false for not ready. Omit to leave readiness unchanged. Marking a criterion ready never verifies its parent. Use requirement-set-verification to verify a requirement.'),
        ];
    }
}
