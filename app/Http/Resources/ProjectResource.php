<?php

namespace App\Http\Resources;

use App\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->sqid,
            'name' => $this->name,
            'description' => $this->description,
            'locale' => $this->locale,
            'is_public' => $this->slug !== null,
            'slug' => $this->slug,
            'export_slug' => str($this->name)->slug()->toString() ?: 'project',
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'activity_at' => $this->activity_at,
            'read_at' => $this->whenLoaded('participants', fn() => $this->participants->firstWhere('account_id', $request->user()?->id)?->read_at),
            'archived_at' => $this->archived_at,

            'actors' => ActorResource::collection($this->whenLoaded('actors')),
            'features' => FeatureResource::collection($this->whenLoaded('features')),
            'participants' => ParticipantResource::collection($this->whenLoaded('participants')),
            'invitations' => InvitationResource::collection($this->whenLoaded('invitations')),

            'requirements_count' => $this->requirements_count,
            'non_draft_requirements_count' => $this->non_draft_requirements_count,
            'blocked_requirements_count' => $this->blocked_requirements_count,
            'criteria_count' => $this->criteria_count,
            'unknowns_count' => $this->unknowns_count,
            'collaborators_count' => $this->when(
                $this->relationLoaded('participants') && in_array(
                    $this->participants->firstWhere('account_id', $request->user()?->id)?->role,
                    Role::COLLABORATORS,
                    true,
                ),
                $this->collaborators_count,
            ),
            'completed_requirements_count' => $this->completed_requirements_count,
        ];
    }
}
