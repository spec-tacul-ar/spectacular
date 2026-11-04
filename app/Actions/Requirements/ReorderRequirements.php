<?php

namespace App\Actions\Requirements;

use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ReorderRequirements
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('project'));
    }

    public function rules(): array
    {
        return [
            'requirements' => ['nullable', 'array'],
            'requirements.*.feature_id' => ['required', 'integer', 'min:0'],
            'requirements.*.id' => ['required', 'integer', 'min:0'],
            'requirements.*.weight' => ['required', 'integer', 'min:0', 'max:250'],
        ];
    }

    public function handle(Project $project, array $validated): array
    {
        return DB::transaction(function () use ($project, $validated) {
            $project->loadMissing(['features', 'requirements']);

            foreach ($validated['requirements'] ?? [] as $requirement) {
                if ($project->features->contains($requirement['feature_id'])) {
                    $project->requirements->find($requirement['id'])->update($requirement);
                }
            }

            return $project->requirements->map(fn ($requirement) => [
                'id' => $requirement->sqid,
                'feature_id' => $requirement->feature_sqid,
                'weight' => $requirement->weight,
            ])->toArray();
        });
    }
}
