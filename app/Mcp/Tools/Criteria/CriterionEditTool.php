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
    'Edits an acceptance condition or its completion flag. '
    . 'Read its parent requirement before implementing or reporting completion; draft requirements and their criteria must not be implemented. '
    . 'True is_complete means this condition was verified, not that the entire requirement was verified. '
    . 'Editing a criterion can invalidate requirement completion. '
    . 'Use criterion-move to change its requirement and criterion-reorder for display order. '
    . 'Omitted fields stay unchanged; null clears nullable fields. '
    . 'Only owners/editors may write to active specifications. '
    . 'Writes append revisions and cannot change comments, feedback, accounts, collaborators, timestamps or history.',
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
            'is_complete' => $schema->boolean()->description('True only after this acceptance condition is verified; false reopens it. Defaults to false. Criterion completion never completes the parent requirement; use requirement-set-completion for verified requirement completion.'),
        ];
    }
}
