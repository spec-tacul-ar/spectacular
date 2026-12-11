<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\Criterion;
use Illuminate\Auth\Access\Response;
use Illuminate\Auth\Access\HandlesAuthorization;

class CriterionPolicy
{
    use HandlesAuthorization;

    public function create(Account $account): Response
    {
        return Response::allow();
    }

    public function collaborate(Account $account, Criterion $criterion): Response
    {
        return $account->canCollaborate($criterion, 'features.requirements.criteria')
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the Account can update the model.
     *
     * @param  \App\Models\Account  $account
     * @param  \App\Models\Criterion  $criterion
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function view(Account $account, Criterion $criterion): Response
    {
        return $account->canView($criterion, 'features.requirements.criteria')
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the Account can update the model.
     *
     * @param  \App\Models\Account  $account
     * @param  \App\Models\Criterion  $criterion
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function update(Account $account, Criterion $criterion): Response
    {
        if ($this->view($account, $criterion)->denied()) {
            return Response::denyAsNotFound();
        }

        return $account->canEdit($criterion, 'features.requirements.criteria')
            ? Response::allow()
            : Response::deny();
    }

    /**
     * Determine whether the Account can delete the model.
     *
     * @param  \App\Models\Account  $account
     * @param  \App\Models\Criterion  $criterion
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function delete(Account $account, Criterion $criterion): Response
    {
        if ($this->view($account, $criterion)->denied()) {
            return Response::denyAsNotFound();
        }

        return $account->canEdit($criterion, 'features.requirements.criteria')
            ? Response::allow()
            : Response::deny();
    }
}
