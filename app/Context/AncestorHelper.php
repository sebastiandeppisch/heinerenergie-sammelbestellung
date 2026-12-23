<?php

declare(strict_types=1);

namespace App\Context;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;

trait AncestorHelper
{
    public function isActingAsAncestorAdmin(User $user, Group $group): bool
    {
        $group->loadMissing('parent');
        foreach ($group->ancestors() as $ancestor) {
            if ($this->isActingAsDirectAdmin($user, $ancestor)) {
                return true;
            }
        }

        return false;
    }

    public function isActingAsTransitiveAdmin(User $user, Group $group): bool
    {
        if ($this->isActingAsDirectAdmin($user, $group)) {
            return true;
        }

        if ($this->isActingAsAncestorAdmin($user, $group)) {
            return true;
        }

        return false;
    }

    public function isActingAsTransitiveMember(User $user, Group $group): bool
    {
        if ($this->isActingAsDirectMember($user, $group)) {
            return true;
        }

        if ($this->isActingAsAncestorMember($user, $group)) {
            return true;
        }

        return false;
    }

    public function isActingAsAncestorMember(User $user, Group $group): bool
    {
        foreach ($group->ancestors() as $ancestor) {
            if ($this->isActingAsDirectMember($user, $ancestor)) {
                return true;
            }
        }

        return false;
    }

    public function isActingAsDirectMemberOrAdmin(User $user, Group $group): bool
    {

        if ($this->isActingAsDirectAdmin($user, $group)) {
            return true;
        }

        if ($this->isActingAsDirectMember($user, $group)) {
            return true;
        }

        return false;
    }

    public function isActingAsTransitiveMemberOrAdmin(User $user, Group $group): bool
    {
        if ($this->isActingAsTransitiveAdmin($user, $group)) {
            return true;
        }

        if ($this->isActingAsTransitiveMember($user, $group)) {
            return true;
        }

        return false;
    }

    public function isActingAsAncestorMemberOrAdmin(User $user, Group $group): bool
    {
        if ($this->isActingAsAncestorAdmin($user, $group)) {
            return true;
        }

        if ($this->isActingAsAncestorMember($user, $group)) {
            return true;
        }

        return false;
    }

    public function isActingWithRole(User $user, Group $group, GroupRole $role): bool
    {
        if ($this->isActingAsSystemAdmin($user) || $this->isActingAsTransitiveAdmin($user, $group)) {
            return true;
        }

        if ($this->isActingWithDirectRole($user, $group, $role)) {
            return true;
        }

        return $group->ancestors()->contains(fn (Group $ancestor): bool => $this->isActingWithDirectRole($user, $ancestor, $role));
    }

    public function isActingWithRoleAnywhere(User $user, GroupRole $role): bool
    {
        if ($this->isActingAsSystemAdmin($user)) {
            return true;
        }

        $currentGroup = $this->getCurrentGroup();

        return $currentGroup !== null && $this->isActingWithRole($user, $currentGroup, $role);
    }

    /**
     * @return list<GroupRole>
     */
    public function rolesInCurrentGroup(User $user): array
    {
        $currentGroup = $this->getCurrentGroup();

        return array_values(array_filter(
            GroupRole::cases(),
            fn (GroupRole $role): bool => $currentGroup === null
                ? $this->isActingAsSystemAdmin($user)
                : $this->isActingWithRole($user, $currentGroup, $role),
        ));
    }
}
