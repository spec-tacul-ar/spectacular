<?php

namespace App\Actions\Participants;

use App\Http\Resources\ParticipantResource;
use App\Models\Participant;
use App\Models\Project;
use App\Rules\Authorised;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Routing\Router;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class IndexParticipants
{
    use AsAction;

    public static function routes(Router $router): void
    {
        $router->get('participants', static::class)
            ->middleware('sqids:project_id');
    }

    public function rules(): array
    {
        return [
            'project_id' => ['required', 'integer', new Authorised('collaborate', Project::class)],
        ];
    }

    public function handle(array $validated)
    {
        return Participant::query()
            ->collaborators()
            ->where('project_id', $validated['project_id'])
            ->with('account')
            ->get();
    }

    public function asController(ActionRequest $request): ResourceCollection
    {
        return ParticipantResource::collection($this->handle($request->validated()));
    }
}
