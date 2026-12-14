<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Account;
use App\Models\Participant;
use Illuminate\Auth\Access\Response;
use Illuminate\Auth\Access\HandlesAuthorization;

class ParticipantPolicy
{
    use HandlesAuthorization;

    public function create(Account $account): Response
    {
        return Response::allow();
    }

    /**
     * Determine whether the Account can view the model.
     *
     * @param  \App\Models\Account  $account
     * @param  \App\Models\Participant  $participant
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function view(Account $account, Participant $participant): Response
    {
        return $participant->role !== Role::FOLLOWER && $account->canView($participant, 'participants')
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the Account can update the model.
     *
     * @param  \App\Models\Account  $account
     * @param  \App\Models\Participant  $participant
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function update(Account $account, Participant $participant): Response
    {
        if ($this->view($account, $participant)->denied()) {
            return Response::denyAsNotFound();
        }

        if ($participant->project->isArchived()) {
            return Response::deny();
        }

        $owners = $participant->project->participants()
            ->where('role', Role::OWNER)
            ->get();

        $me = $owners->firstWhere('account_id', $account->id);

        if (!$me) {
            return Response::deny();
        }

        if ($participant->role === Role::OWNER) {
            if ($owners->count() === 1) {
                return Response::deny();
            }

            if ($participant->updated_at->isBefore($me->updated_at)) {
                return Response::deny();
            }

            if ($participant->updated_at->equalTo($me->updated_at) && $participant->isNot($me)) {
                return Response::deny();
            }
        }

        return Response::allow();
    }

    /**
     * Determine whether the Account can delete the model.
     *
     * @param  \App\Models\Account  $account
     * @param  \App\Models\Participant  $participant
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function delete(Account $account, Participant $participant): Response
    {
        if ($this->view($account, $participant)->denied()) {
            return Response::denyAsNotFound();
        }

        // Get my role in this project
        $me = $participant->project->participants()->whereBelongsTo($account)->first();

        // If I'm not in this project, reject.
        if (!$me) {
            return Response::deny();
        }

        if ($participant->project->isArchived() && $participant->isNot($me)) {
            return Response::deny();
        }

        // If I'm an owner
        if ($me->role === Role::OWNER) {
            // If it's me, check there's another owner to take my place
            if ($participant->is($me)) {
                return $participant->project->participants()->where('role', Role::OWNER)->count() > 1
                    ? Response::allow()
                    : Response::deny();
            }

            // If the other user is an owner and older than us, reject.
            if ($participant->role === Role::OWNER && $participant->updated_at->isBefore($me->updated_at)) {
                return Response::deny();
            }

            // I'm an owner so I can delete them.
            return Response::allow();
        }

        // You can always remove yourself if you're not an owner
        return $participant->account->is($account)
            ? Response::allow()
            : Response::deny();
    }
}
