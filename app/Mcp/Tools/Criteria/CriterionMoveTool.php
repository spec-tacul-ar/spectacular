<?php

namespace App\Mcp\Tools\Criteria;

use App\Models\Requirement;
use App\Models\Criterion;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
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
#[Name('criterion-move')]
#[Description(
    'Moves a criterion into another requirement within the same active specification. '
    . 'Existing IDs, content and revisions are retained; a new revision records the parent change. '
    . 'It appends to destination display order; use criterion-reorder afterwards. '
    . 'Cross-specification moves are forbidden. '
    . 'Both source and destination require edit access. '
    . 'Moving changes activity on both parents and can invalidate verification. '
    . 'Only owners/editors may write to active specifications. '
    . 'Writes append revisions and cannot change accounts, collaborators, timestamps or history.',
)]
class CriterionMoveTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
            'requirement_id' => ['required', 'string'],
        ]);
        $criterion_id = $request->decodeSqid('id');
        $criterion = $criterion_id === null ? null : Criterion::find($criterion_id);
        if (!$criterion) {
            throw ValidationException::withMessages(['id' => 'Item not found or cannot be edited.']);
        }

        if (!$request->user()->can('update', $criterion)) {
            throw ValidationException::withMessages(['id' => 'Item not found or cannot be edited.']);
        }

        $requirement_id = $request->decodeSqid('requirement_id');
        $requirement = $requirement_id === null ? null : Requirement::find($requirement_id);
        if (!$requirement) {
            throw ValidationException::withMessages(['id' => 'Item not found or cannot be edited.']);
        }

        if (!$request->user()->can('update', $requirement)) {
            throw ValidationException::withMessages(['id' => 'Item not found or cannot be edited.']);
        }
        if ($criterion->project->id !== $requirement->project->id) {
            throw ValidationException::withMessages(['requirement_id' => 'Items can only be moved within the same specification.']);
        }
        $old_requirement_id = $criterion->requirement_id;
        if ($old_requirement_id !== $requirement->id) {
            DB::transaction(function () use ($criterion, $requirement, $old_requirement_id) {
                $criterion->requirement()->associate($requirement);
                $criterion->weight = min(250, ($requirement->criteria()->max('weight') ?? -1) + 1);
                $criterion->save();

                Requirement::find($old_requirement_id)
                    ?->setRelation('project', $criterion->project)
                    ->invalidateVerification();
            });
        }
        return Response::structured(['success' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('Opaque ID of the current criterion to move.')->required(),
            'requirement_id' => $schema->string()->description('Destination requirement ID in the same specification.')->required(),
        ];
    }
}
