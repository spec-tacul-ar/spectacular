<?php

namespace App\Actions\Projects;

use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UnpublishProject
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('publish', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/unpublish', static::class);
    }

    public function handle(Project $project): Project
    {
        $project->slug?->delete();

        return $project->setRelation('slug', null);
    }

    public function asController(Project $project): ProjectResource
    {
        $project = $this->handle($project);

        return new ProjectResource($project);
    }
}
