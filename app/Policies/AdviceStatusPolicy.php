<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\AdviceStatus;
use App\Models\Group;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

class AdviceStatusPolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    public function create(User $user, Group $group): bool
    {
        return $this->isGroupAdmin($user, $group);
    }

    public function update(User $user, AdviceStatus $advicestatus): bool
    {
        return $this->isGroupAdmin($user, $advicestatus->ownerGroup);
    }

    public function delete(User $user, AdviceStatus $advicestatus): bool
    {
        return $this->isGroupAdmin($user, $advicestatus->ownerGroup);
    }

    private function isGroupAdmin(User $user, Group $group): bool
    {
        if ($this->groupContext->isActingAsSystemAdmin($user)) {
            return true;
        }

        if ($this->groupContext->isActingAsDirectAdmin($user, $group)) {
            return true;
        }

        return false;
    }

    public function view(User $user, AdviceStatus $status): bool
    {
        $status->loadMissing('ownerGroup');

        $group = $status->ownerGroup;

        if ($this->groupContext->isActingWithRole($user, $group, GroupRole::ADVISOR)) {
            return true;
        }

        if ($group->parent_id === null) {
            return false;
        }

        foreach ($group->ancestors() as $parentGroup) {
            if ($this->groupContext->isActingWithRole($user, $parentGroup, GroupRole::ADVISOR)) {
                return true;
            }
        }

        return false;
    }
}
