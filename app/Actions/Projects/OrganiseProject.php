<?php

namespace App\Actions\Projects;

use App\Actions\Actors\ReorderActors;
use App\Actions\Features\ReorderFeatures;
use App\Actions\Requirements\ReorderRequirements;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Models\Project;

class OrganiseProject
{
    use AsAction;

    public function __construct(
        private ReorderActors $reorder_actors,
        private ReorderFeatures $reorder_features,
        private ReorderRequirements $reorder_requirements,
    ) {}

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/organise', static::class)
            ->middleware('sqids:actors.*.id,features.*.id,requirements.*.id,requirements.*.feature_id');
    }

    public function rules(): array
    {
        return [
            ...$this->reorder_actors->rules(),
            ...$this->reorder_features->rules(),
            ...$this->reorder_requirements->rules(),
        ];
    }

    public function handle(Project $project, array $validated): array
    {
        $project->load(['actors', 'features', 'requirements']);

        return DB::transaction(function () use ($project, $validated) {
            $actors = $this->reorder_actors->handle($project, $validated);
            $features = $this->reorder_features->handle($project, $validated);
            $requirements = $this->reorder_requirements->handle($project, $validated);

            return [
                'actors' => $actors,
                'features' => $features,
                'requirements' => $requirements,
            ];
        });
    }

    public function asController(ActionRequest $request, Project $project): JsonResource
    {
        $weights = $this->handle($project, $request->validated());

        return new JsonResource($weights);
    }
}
