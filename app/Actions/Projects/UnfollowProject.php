<?php

namespace App\Actions\Projects;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UnfollowProject
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('view', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/unfollow', static::class);
    }

    public function handle(Account $account, Project $project): void
    {
        $project->participants()->forAccount($account)->where('role', Role::FOLLOWER)->delete();
    }

    public function asController(ActionRequest $request, Project $project): Response
    {
        $this->handle($request->user(), $project);

        return response()->noContent();
    }
}
