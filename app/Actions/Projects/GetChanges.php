<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetChanges
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('collaborate', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->get('projects/{project}/changes', static::class);
    }

    public function rules(): array
    {
        return [
            'since' => ['required', 'date', 'before_or_equal:now'],
        ];
    }

    public function handle(Project $project, string $since): array
    {
        $since = Carbon::parse($since)->utc();

        if (!$project->hasChangesAvailableSince($since)) {
            throw ValidationException::withMessages([
                'since' => 'Project history is unavailable for this checkpoint. Fetch the full specification again.',
            ]);
        }

        $changes = [];

        if ($project->revisions()->afterTime($since)->doesntExist()) {
            return $changes;
        }

        $relations = ['actors', 'assignments', 'criteria', 'features', 'requirements', 'unknowns'];

        foreach ($relations as $relation) {
            $changes[$relation] = $project->{$relation}()
                ->withTrashed()
                ->withHistorySince($since)
                ->get()
                ->map(fn($model) => [
                    'id' => $model->sqid,
                    ...$model->getChangesSince($since),
                ])
                ->values()
                ->all();
        }

        $project_changes = $project->getChangesSince($since);

        if ($project_changes) {
            $changes['project'] = [
                'id' => $project->sqid,
                ...$project_changes,
            ];
        }

        return array_filter($changes);
    }

    public function asController(ActionRequest $request, Project $project): JsonResource
    {
        $changes = $this->handle($project, $request->validated('since'));

        return new JsonResource($changes);
    }
}
