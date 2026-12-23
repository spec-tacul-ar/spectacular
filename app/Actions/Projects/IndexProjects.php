<?php

namespace App\Actions\Projects;

use App\Http\Resources\ProjectResource;
use App\Models\Account;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Routing\Router;
use Lorisleiva\Actions\Concerns\AsAction;

class IndexProjects
{
    use AsAction;

    public static function routes(Router $router): void
    {
        $router->get('projects', static::class);
    }

    public function handle(Account $account): LengthAwarePaginator
    {
        return $account->projects()
            ->withMax('revisions as activity_at', 'timestamp')
            ->withCount([
                'collaborators',
                'criteria',
                'requirements',
                'requirements as blocked_requirements_count' => fn($query) => $query->whereNotNull('blocked_reason'),
                'unknowns',
                'requirements as non_draft_requirements_count' => fn($query) => $query->draft(false),
                'requirements as verified_requirements_count' => fn($query) => $query->draft(false)->verified(),
            ])
            ->with([
                'participants' => fn($query) => $query->whereBelongsTo($account),
                'slug',
            ])
            ->orderBy('name', 'asc')
            ->paginate(100)
            ->withQueryString();
    }

    public function asController(Request $request): ResourceCollection
    {
        $projects = $this->handle($request->user());

        return ProjectResource::collection($projects);
    }
}
