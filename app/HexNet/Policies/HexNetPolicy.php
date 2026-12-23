<?php

declare(strict_types=1);

namespace App\HexNet\Policies;

use App\Enums\GroupRole;
use App\HexNet\Models\HexNet;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * A HexaNetz is seen by mappers of its group, of its subgroups and of its ancestors, not by neighbouring groups.
 * Mappers edit its content, everything that defines the campaign stays with the admins.
 */
class HexNetPolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function view(User $user, HexNet $hexNet): bool
    {
        $currentGroup = $this->groupContext->getCurrentGroup();

        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER)
            && $currentGroup !== null
            && in_array((int) $hexNet->group_id, array_map(intval(...), [...$currentGroup->getHierarchyIds(), ...$currentGroup->getSubtreeIds()]), true);
    }

    public function create(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::ADMIN);
    }

    public function updateContent(User $user, HexNet $hexNet): bool
    {
        return $this->groupContext->isActingWithRole($user, $hexNet->group, GroupRole::MAPPER);
    }

    public function update(User $user, HexNet $hexNet): bool
    {
        return $this->groupContext->isActingAsTransitiveAdmin($user, $hexNet->group);
    }

    public function delete(User $user, HexNet $hexNet): bool
    {
        return $this->groupContext->isActingAsTransitiveAdmin($user, $hexNet->group);
    }
}
