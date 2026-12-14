<?php

namespace App\Actions\Projects;

use App\Models\Account;
use App\Models\Participant;
use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class MarkProjectAsRead
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('markAsRead', $request->route('project'));
    }

    public static function routes(Router $router): void
    {
        $router->post('projects/{project}/read', static::class);
    }

    public function rules(): array
    {
        return [
            'activity_at' => ['required', 'date', 'before_or_equal:now'],
        ];
    }

    public function handle(Account $account, Project $project, Carbon $activity_at): void
    {
        Participant::withoutTimestamps(function () use ($account, $project, $activity_at) {
            return $account->participants()
                ->whereBelongsTo($project)
                ->where(function ($query) use ($activity_at) {
                    return $query->whereNull('read_at')->orWhere('read_at', '<', $activity_at);
                })
                ->update(['read_at' => $activity_at]);
        });
    }

    public function asController(ActionRequest $request, Project $project): Response
    {
        $this->handle($request->user(), $project, $request->date('activity_at'));

        return response()->noContent();
    }
}
