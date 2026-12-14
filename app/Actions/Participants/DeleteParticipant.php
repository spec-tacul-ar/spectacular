<?php

namespace App\Actions\Participants;

use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Models\Participant;

class DeleteParticipant
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('delete', $request->route('participant'));
    }

    public static function routes(Router $router): void
    {
        $router->post('participants/{participant}/delete', static::class);
    }

    public function handle(Participant $participant): void
    {
        $participant->delete();
    }

    public function asController(Participant $participant): Response
    {
        $this->handle($participant);

        return response()->noContent();
    }
}
