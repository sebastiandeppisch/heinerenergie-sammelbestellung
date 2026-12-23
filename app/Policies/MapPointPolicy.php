<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\MapPoint;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

class MapPointPolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function create(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function update(User $user, MapPoint $mapPoint): bool
    {
        return $this->groupContext->isActingWithRole($user, $mapPoint->group, GroupRole::MAPPER);
    }

    public function delete(User $user, MapPoint $mapPoint): bool
    {
        return $this->groupContext->isActingWithRole($user, $mapPoint->group, GroupRole::MAPPER);
    }

    /**
     * Imported points belong to the current group, so importing needs a selected group.
     */
    public function import(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function export(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }
}
