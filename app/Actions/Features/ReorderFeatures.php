<?php

namespace App\Actions\Features;

use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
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

    public function rules(): array
    {
        return [
            'features' => ['nullable', 'array'],
            'features.*.id' => ['required', 'integer', 'min:0'],
            'features.*.weight' => ['required', 'integer', 'min:0', 'max:250'],
        ];
    }

    public function handle(Project $project, array $validated): array
    {
        return DB::transaction(function () use ($project, $validated) {
            $project->loadMissing('features');

            foreach ($validated['features'] ?? [] as $feature) {
                $project->features->find($feature['id'])->update($feature);
            }

            return $project->features->map(fn ($feature) => [
                'id' => $feature->sqid,
                'weight' => $feature->weight,
            ])->toArray();
        });
    }
}
