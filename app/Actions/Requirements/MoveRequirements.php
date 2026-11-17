<?php

namespace App\Actions\Requirements;

use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Router;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MoveRequirements
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/requirements/move', static::class)
            ->middleware('sqids:requirements.*.id,requirements.*.feature_id');
    }

    public function rules(): array
    {
        return [
            'requirements' => ['present', 'array'],
            'requirements.*' => ['required', 'array:feature_id,id'],
            'requirements.*.feature_id' => ['required', 'integer', 'min:0'],
            'requirements.*.id' => ['required', 'integer', 'min:0', 'distinct'],
        ];
    }

    public function handle(Project $project, array $validated): array
    {
        return DB::transaction(function () use ($project, $validated) {
            $feature_ids = $project->features()->pluck('id');

            $requirements = $project->requirements()
                ->with('feature')
                ->whereKey(array_column($validated['requirements'], 'id'))
                ->get()
                ->keyBy('id');

            return collect($validated['requirements'])
                ->whereIn('id', $requirements->keys())
                ->whereIn('feature_id', $feature_ids)
                ->map(function ($item) use ($requirements) {
                    $requirement = $requirements[$item['id']];
                    
                    $requirement->fill($item);

                    if ($requirement->isDirty('feature_id')) {
                        $requirement->weight = null;
                        $requirement->feature->trackActivity();
                        $requirement->unsetRelation('feature');
                    }

                    if ($requirement->isDirty()) {
                        $requirement->save();
                    }

                    return [
                        'id' => $requirement->sqid,
                        'feature_id' => $requirement->feature_sqid,
                        'weight' => $requirement->weight,
                    ];
                })
                ->values()
                ->toArray();
        });
    }
    public function asController(ActionRequest $request, Project $project): JsonResource
    {
        return new JsonResource($this->handle($project, $request->validated()));
    }

}
