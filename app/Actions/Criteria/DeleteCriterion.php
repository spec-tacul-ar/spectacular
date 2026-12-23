<?php

namespace App\Actions\Criteria;

use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Models\Criterion;

class DeleteCriterion
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('delete', $request->route('criterion'));
    }

    public static function routes(Router $router): void
    {
        $router->post('criteria/{criterion}/delete', static::class);
    }

    public function handle(Criterion $criterion): void
    {
        $criterion->deleteOrFail();
    }

    public function asController(Criterion $criterion): Response
    {
        $this->handle($criterion);

        return response()->noContent();
    }
}
