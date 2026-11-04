<?php

namespace App\Mcp\Tools\Features;

use App\Actions\Features\ReorderFeatures;
use App\Models\Project;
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
#[Name('feature-reorder')]
#[Description(
    'Sets the display order of all features in one project. '
    . 'Provide feature IDs under that parent in the desired order. '
    . 'Omitted siblings have their weights cleared; foreign or deleted IDs are ignored and duplicates are rejected. '
    . 'Read the current siblings immediately before calling. '
    . 'Changes only ordering weights and preserves IDs, content and child items. '
    . 'Only owners/editors may write to active specifications. '
    . 'Writes append revisions and cannot change comments, feedback, accounts, collaborators, timestamps or history.',
)]
class FeatureReorderTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'project_id' => ['required', 'string'],
            'ids' => ['present', 'array'],
            'ids.*' => ['required', 'string', 'distinct:strict'],
        ]);
        $project_id = $request->decodeSqid('project_id');
        $project = $project_id === null ? null : Project::find($project_id);
        if (!$project) {
            throw ValidationException::withMessages(['id' => 'Item not found or cannot be edited.']);
        }

        if (!$request->user()->can('update', $project)) {
            throw ValidationException::withMessages(['id' => 'Item not found or cannot be edited.']);
        }

        $ids = $validated['ids'];

        DB::transaction(function () use ($project, $ids) {
            $items = $project->features()->lockForUpdate()->get()->keyBy('sqid');
            $project->setRelation('features', $items->values());
            $features = [];
            foreach (array_values($ids) as $position => $id) {
                $features[] = $items[$id]->id ?? -$position - 1;
            }
            (new ReorderFeatures())->handle($project, ['features' => $features]);
        });

        return Response::structured(['success' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->string()->description('Opaque ID of the project whose features should be reordered.')->required(),
            'ids' => $schema->array()->items($schema->string())->unique()->description('Sibling IDs in desired display order. Omitted siblings have their weights cleared.')->required(),
        ];
    }
}
