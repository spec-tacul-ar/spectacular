<?php

namespace App\Actions\Invitations;

use App\Enums\Role;
use App\Models\Invitation;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class AcceptInvitation
{
    use AsAction;

    public static function routes(Router $router): void
    {
        $router->post('invitations/{invitation}/accept', static::class);
    }

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('invitation'));
    }

    public function handle(Request $request, Invitation $invitation): void
    {
        $project = $invitation->project;

        $participant = $project->participants()->forAccount($request->user())->first();

        if (!$participant) {
            $project->addParticipant($request->user(), $invitation->role);
        } elseif ($participant->role === Role::FOLLOWER) {
            $participant->update(['role' => $invitation->role]);
        }

        $invitation->delete();
    }

    public function asController(Request $request, Invitation $invitation): Response
    {
        $this->handle($request, $invitation);

        return response()->noContent();
    }
}
