<?php

namespace App\Mcp\Tools\Criteria;

use App\Actions\Criteria\DeleteCriterion;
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
#[IsDestructive(true)]
#[IsOpenWorld(false)]
#[Name('criterion-delete')]
#[Description(
    'Soft-deletes a current criterion and records its removal while retaining prior revisions. '
    . 'The parent requirement and its other children remain in place. '
    . 'Removal changes requirement activity and can invalidate completion. '
    . 'Comments and feedback are retained. '
    . 'No purge, restore, rollback or history edits are available. '
    . 'Returns success; live clients receive removal events. '
    . 'Only owners/editors may write to active specifications. '
    . 'Writes append revisions and cannot change comments, feedback, accounts, collaborators, timestamps or history.',
)]
class CriterionDeleteTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $criterion = Criterion::find($request->decodeSqid('id'));

        if (!$criterion || !$request->user()->can('delete', $criterion)) {
            throw ValidationException::withMessages(['id' => 'Item not found or cannot be deleted.']);
        }

        (new DeleteCriterion())->handle($criterion);

        return Response::structured(['success' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('Opaque ID of the current criterion to soft-delete.')->required(),
        ];
    }
}
