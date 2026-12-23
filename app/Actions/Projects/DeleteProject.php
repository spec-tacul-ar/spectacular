<?php

namespace App\Actions\Projects;

use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Models\Project;

class DeleteProject
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('delete', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/delete', static::class);
    }

    public function handle(Project $project): void
    {
        DB::transaction(fn() => $project->forceDelete());
    }

    public function asController(Project $project): Response
    {
        $this->handle($project);

        return response()->noContent();
    }
}
