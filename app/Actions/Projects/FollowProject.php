<?php

namespace App\Actions\Projects;

use App\Enums\Role;
use App\Http\Resources\ProjectResource;
use App\Models\Account;
use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class FollowProject
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('follow', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/follow', static::class);
    }

    public function handle(Account $account, Project $project): Project
    {
        $participant = $project->participants()->forAccount($account)->first();

        if (!$participant) {
            $participant = $project->participants()->make(['role' => Role::FOLLOWER]);
            $participant->account()->associate($account);
            $participant->read_at = $project->activity_at ?? $project->updated_at;
            $participant->save();
        }

        return $project->load(['participants' => fn($query) => $query->forAccount($account)]);
    }

    public function asController(ActionRequest $request, Project $project): ProjectResource
    {
        $project = $this->handle($request->user(), $project);

        return new ProjectResource($project);
    }
}
