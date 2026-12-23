<?php

namespace App\Actions\Criteria;

use App\Http\Resources\CriterionResource;
use App\Models\Criterion;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ToggleCriterion
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('criterion'));
    }

    public static function routes(Router $router): void
    {
        $router->post('criteria/{criterion}/toggle', static::class);
    }

    public function rules(): array
    {
        return [
            'is_complete' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Criterion $criterion, bool $isComplete = true): Criterion
    {
        $criterion->updateOrFail(['is_complete' => $isComplete]);

        return $criterion;
    }

    public function asController(ActionRequest $request, Criterion $criterion): CriterionResource
    {
        $criterion = $this->handle($criterion, $request->boolean('is_complete', true));

        return new CriterionResource($criterion);
    }
}
