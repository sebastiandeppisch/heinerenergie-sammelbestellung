<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\Advice;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

class AdvicePolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    // private int $cacheSeconds = 10 * 60;

    public function viewAny(User $user): bool
    {
        return $this->groupContext->isActingWithRoleAnywhere($user, GroupRole::ADVISOR);
    }

    public function view(User $user, Advice $advice): bool
    {
        return $this->isAssigned($user, $advice) || $this->groupContext->isActingAsTransitiveAdmin($user, $advice->group);
    }

    public function viewDataProtected(User $user, Advice $advice): bool
    {

        if ($advice->advisor_id !== null) {
            return $this->view($user, $advice);
        }
        if ($this->groupContext->isActingWithRole($user, $advice->group, GroupRole::ADVISOR)) {
            return true;
        }

        return $this->view($user, $advice);
    }

    public function create(User $user): bool
    {
        // Guests create advices through the public forms, which do not ask this policy.
        return $this->viewAny($user);
    }

    public function update(User $user, Advice $advice): bool
    {
        return $this->view($user, $advice);
    }

    public function delete(User $user, Advice $advice): bool
    {
        return $this->groupContext->isActingAsSystemAdmin($user);
    }

    public function addAdvisors(User $user, Advice $advice): bool
    {
        return $this->update($user, $advice);
    }

    public function transfer(User $user, Advice $advice): bool
    {
        return $this->update($user, $advice);
    }

    public function storeComment(User $user, Advice $advice): bool
    {
        return $this->update($user, $advice);
    }

    public function unassign(User $user, Advice $advice): bool
    {
        return $this->update($user, $advice);
    }

    /**
     * Advices are assigned and shared across groups, so the role may come from another group than the one of the advice.
     */
    private function isAssigned(User $user, Advice $advice): bool
    {
        if ($advice->advisor_id !== $user->id && ! $advice->shares_ids->contains($user->id)) {
            return false;
        }

        return $this->groupContext->isActingWithRoleAnywhere($user, GroupRole::ADVISOR);
    }
}
