<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Context\GroupContextContract;
use App\Enums\GroupRole;
use App\Models\User;

trait GroupContextHelper
{
    public function __construct(private GroupContextContract $groupContext) {}

    public function before(User $user): ?bool
    {
        if ($this->groupContext->isActingAsSystemAdmin($user)) {
            return true;
        }

        return null;
    }

    /**
     * System admins are already granted access via `before()`. This covers members with the role in the currently
     * active group.
     */
    private function hasRoleInCurrentGroup(User $user, GroupRole $role): bool
    {
        $currentGroup = $this->groupContext->getCurrentGroup();

        return $currentGroup !== null && $this->groupContext->isActingWithRole($user, $currentGroup, $role);
    }
}
