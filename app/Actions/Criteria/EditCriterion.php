<?php

namespace App\Actions\Criteria;

use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Routing\Router;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Http\Resources\CriterionResource;
use App\Models\Criterion;

class EditCriterion
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('criterion'));
    }

    public static function routes(Router $router): void
    {
        $router->post('criteria/{criterion}/edit', static::class);
    }

    public function rules(): array
    {
        return [
            'is_complete' => ['sometimes', 'required', 'boolean'],
            'name' => ['sometimes', 'required', 'string', 'max:250'],
            'weight' => ['sometimes', 'nullable', 'integer', 'between:0,250'],
        ];
    }

    public function handle(Criterion $criterion, array $validated): Criterion
    {
        $criterion->updateOrFail($validated);

        return $criterion;
    }

    public function asController(ActionRequest $request, Criterion $criterion): CriterionResource
    {
        $criterion = $this->handle($criterion, $request->validated());

        return new CriterionResource($criterion);
    }
}
