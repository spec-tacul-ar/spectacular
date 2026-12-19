<?php

namespace App\Actions\Projects;

use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class PublishProject
{
    use AsAction;

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/publish', static::class);
    }

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('publish', $request->route('project'));
    }

    public function rules(ActionRequest $request): array
    {
        return [
            'slug' => [
                'required',
                'string','max:100',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('slugs', 'name')->ignore($request->route('project')->slug?->id),
            ],
        ];
    }

    public function handle(Project $project, string $slug): Project
    {
        $record = $project->slug()->updateOrCreate([], ['name' => $slug]);

        return $project->setRelation('slug', $record);
    }

    public function asController(ActionRequest $request, Project $project): ProjectResource
    {
        $project = $this->handle($project, $request->validated('slug'));

        return new ProjectResource($project);
    }
}
