<?php

declare(strict_types=1);

namespace App\Context;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;

class GlobalGroupContext implements GroupContextContract
{
    use AncestorHelper;

    public function getCurrentGroup(): ?Group
    {
        return null;
    }

    public function isActingAsSystemAdmin(User $user): bool
    {
        return $user->isGlobalAdmin();
    }

    public function isActingAsDirectAdmin(User $user, Group $group): bool
    {
        return $user->hasRoleIn($group, GroupRole::ADMIN);
    }

    public function isActingAsDirectMember(User $user, Group $group): bool
    {
        return $group->users->contains($user);
    }

    public function isActingWithDirectRole(User $user, Group $group, GroupRole $role): bool
    {
        return $user->hasRoleIn($group, $role);
    }

    public function isActingWithRoleAnywhere(User $user, GroupRole $role): bool
    {
        return $this->isActingAsSystemAdmin($user) || $user->groupRoles()->whereIn('role', $role->grantedBy())->exists();
    }
}
