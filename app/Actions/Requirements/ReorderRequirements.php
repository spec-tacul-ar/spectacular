<?php

namespace App\Actions\Requirements;

use App\Models\Feature;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ReorderRequirements
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('feature'));
    }

    public static function routes(Router $router): void
    {
        $router->post('features/{feature}/requirements/reorder', static::class)
            ->middleware('sqids:requirements.*');
    }

    public function rules(): array
    {
        return [
            'requirements' => ['present', 'array'],
            'requirements.*' => ['required', 'integer', 'min:0', 'distinct'],
        ];
    }

    public function handle(Feature $feature, array $validated): array
    {
        return DB::transaction(function () use ($feature, $validated) {
            $feature->loadMissing('requirements');
            $weights = array_flip($validated['requirements']);

            foreach ($feature->requirements as $requirement) {
                $requirement->fill(['weight' => $weights[$requirement->id] ?? null]);

                if ($requirement->isDirty()) {
                    $requirement->save();
                }
            }

            return $feature->requirements->map(fn ($requirement) => [
                'id' => $requirement->sqid,
                'feature_id' => $requirement->feature_sqid,
                'weight' => $requirement->weight,
            ])->toArray();
        });
    }

    public function asController(ActionRequest $request, Feature $feature): JsonResource
    {
        return new JsonResource($this->handle($feature, $request->validated()));
    }
}
