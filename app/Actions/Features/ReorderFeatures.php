<?php

namespace App\Actions\Features;

use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ReorderFeatures
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/features/reorder', static::class)
            ->middleware('sqids:features.*');
    }

    public function rules(): array
    {
        return [
            'features' => ['present', 'array'],
            'features.*' => ['required', 'integer', 'min:0', 'distinct'],
        ];
    }

    public function handle(Project $project, array $validated): array
    {
        return DB::transaction(function () use ($project, $validated) {
            $project->loadMissing('features');

            $weights = array_flip($validated['features']);

            foreach ($project->features as $feature) {
                $feature->fill(['weight' => $weights[$feature->id] ?? null]);
                
                if ($feature->isDirty()) {
                    $feature->save();
                }
            }

            return $project->features->map(fn ($feature) => [
                'id' => $feature->sqid,
                'weight' => $feature->weight,
            ])->toArray();
        });
    }
    public function asController(ActionRequest $request, Project $project): JsonResource
    {
        return new JsonResource($this->handle($project, $request->validated()));
    }

}
