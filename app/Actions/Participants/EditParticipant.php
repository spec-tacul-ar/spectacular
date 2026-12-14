<?php

namespace App\Actions\Participants;

use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Routing\Router;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use App\Enums\Role;
use App\Http\Resources\ParticipantResource;
use App\Models\Participant;

class EditParticipant
{
    use AsAction;

    public function authorize(ActionRequest $request): GateResponse
    {
        return Gate::inspect('update', $request->route('participant'));
    }

    public static function routes(Router $router): void
    {
        $router->post('participants/{participant}/edit', static::class);
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(Role::class)->only(Role::COLLABORATORS)],
        ];
    }

    public function handle(Participant $participant, array $validated): Participant
    {
        $participant->update($validated);

        return $participant;
    }

    public function asController(ActionRequest $request, Participant $participant): ParticipantResource
    {
        $participant = $this->handle($participant, $request->validated());

        return new ParticipantResource($participant);
    }
}
