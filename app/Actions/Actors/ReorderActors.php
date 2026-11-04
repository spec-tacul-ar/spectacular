<?php

namespace App\Actions\Actors;

use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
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

    public function rules(): array
    {
        return [
            'actors' => ['nullable', 'array'],
            'actors.*.id' => ['required', 'integer', 'min:0'],
            'actors.*.weight' => ['required', 'integer', 'min:0', 'max:250'],
        ];
    }

    public function handle(Project $project, array $validated): array
    {
        return DB::transaction(function () use ($project, $validated) {
            $project->loadMissing('actors');

            foreach ($validated['actors'] ?? [] as $actor) {
                $project->actors->find($actor['id'])->update($actor);
            }

            return $project->actors->map(fn ($actor) => [
                'id' => $actor->sqid,
                'weight' => $actor->weight,
            ])->toArray();
        });
    }
}
