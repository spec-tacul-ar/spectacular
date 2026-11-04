<?php

namespace App\Actions\Actors;

use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ReorderActors
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/actors/reorder', static::class)
            ->middleware('sqids:actors.*');
    }

    public function rules(): array
    {
        return [
            'actors' => ['present', 'array'],
            'actors.*' => ['required', 'integer', 'min:0', 'distinct'],
        ];
    }

    public function handle(Project $project, array $validated): array
    {
        return DB::transaction(function () use ($project, $validated) {
            $project->loadMissing('actors');

            $weights = array_flip($validated['actors']);

            foreach ($project->actors as $actor) {
                $actor->fill(['weight' => $weights[$actor->id] ?? null]);

                if ($actor->isDirty()) {
                    $actor->save();
                }
            }

            return $project->actors->map(fn ($actor) => [
                'id' => $actor->sqid,
                'weight' => $actor->weight,
            ])->toArray();
        });
    }
    public function asController(ActionRequest $request, Project $project): JsonResource
    {
        return new JsonResource($this->handle($project, $request->validated()));
    }

}
