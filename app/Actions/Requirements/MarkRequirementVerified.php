<?php

namespace App\Actions\Requirements;

use App\Http\Resources\RequirementResource;
use App\Models\Requirement;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MarkRequirementVerified
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('requirement'));
    }

    public static function routes(Router $router): void
    {
        $router->post('requirements/{requirement}/verify', static::class);
    }

    public function handle(Requirement $requirement): Requirement
    {
        if ($requirement->is_blocked) {
            throw ValidationException::withMessages([
                'requirement' => 'Requirements cannot be verified while blocked.',
            ]);
        }

        if ($requirement->criteria()->where('is_complete', false)->exists()) {
            throw ValidationException::withMessages([
                'requirement' => 'Requirements cannot be verified while acceptance criteria are unmet.',
            ]);
        }

        $requirement->markVerified();

        return $requirement;
    }

    public function asController(Requirement $requirement): RequirementResource
    {
        $requirement = $this->handle($requirement);

        return new RequirementResource($requirement);
    }
}
