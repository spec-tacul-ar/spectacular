<?php

namespace App\Actions\Projects;

use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Models\Project;

class OrganiseProject
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/organise', static::class)
            ->middleware('sqids:actors.*.id,features.*.id,requirements.*.id,requirements.*.feature_id');
    }

    public function rules(ActionRequest $request): array
    {
        $project = $request->route('project');
        $project->loadMissing(['actors', 'features', 'requirements']);

        $actor_ids = $project->actors->modelKeys();
        $feature_ids = $project->features->modelKeys();
        $requirement_ids = $project->requirements->modelKeys();

        return [
            'actors' => ['nullable', 'array'],
            'actors.*' => ['required', 'array:id,weight'],
            'actors.*.id' => ['bail', 'required', 'integer', Rule::in($actor_ids)],
            'actors.*.weight' => ['required', 'integer', 'min:0', 'max:250'],
            'features' => ['nullable', 'array'],
            'features.*' => ['required', 'array:id,weight'],
            'features.*.id' => ['bail', 'required', 'integer', Rule::in($feature_ids)],
            'features.*.weight' => ['required', 'integer', 'min:0', 'max:250'],
            'requirements' => ['nullable', 'array'],
            'requirements.*' => ['required', 'array:feature_id,id,weight'],
            'requirements.*.feature_id' => ['bail', 'required', 'integer', Rule::in($feature_ids)],
            'requirements.*.id' => ['bail', 'required', 'integer', Rule::in($requirement_ids)],
            'requirements.*.weight' => ['required', 'integer', 'min:0', 'max:250'],
        ];
    }

    public function handle(Project $project, array $validated): array
    {
        $project->loadMissing(['actors', 'features', 'requirements']);

        return DB::transaction(function () use ($project, $validated) {
            foreach ($validated['actors'] ?? [] as $actor) {
                $project->actors->find($actor['id'])->update($actor);
            }

            foreach ($validated['features'] ?? [] as $feature) {
                $project->features->find($feature['id'])->update($feature);
            }

            foreach ($validated['requirements'] ?? [] as $item) {
                $project->requirements->find($item['id'])->update($item);
            }

            return [
                'actors' => $project->actors->map(fn($actor) => [
                    'id' => $actor->sqid,
                    'weight' => $actor->weight,
                ])->toArray(),

                'features' => $project->features->map(fn($feature) => [
                    'id' => $feature->sqid,
                    'weight' => $feature->weight,
                ])->toArray(),

                'requirements' => $project->requirements->map(fn($requirement) => [
                    'id' => $requirement->sqid,
                    'feature_id' => $requirement->feature_sqid,
                    'weight' => $requirement->weight,
                ])->toArray(),
            ];
        });
    }

    public function asController(ActionRequest $request, Project $project): JsonResource
    {
        $weights = $this->handle($project, $request->validated());

        return new JsonResource($weights);
    }
}
