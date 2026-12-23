<?php

declare(strict_types=1);

namespace App\Context;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;

class NoGroupContext implements GroupContextContract
{
    use AncestorHelper;

    public function getCurrentGroup(): ?Group
    {
        return null;
    }

    public function isActingAsSystemAdmin(User $user): bool
    {
        return false;
    }

    public function isActingAsDirectAdmin(User $user, Group $group): bool
    {
        return false;
    }

    public function isActingAsDirectMember(User $user, Group $group): bool
    {
        return false;
    }

    public function isActingWithDirectRole(User $user, Group $group, GroupRole $role): bool
    {
        return false;
    }
}
