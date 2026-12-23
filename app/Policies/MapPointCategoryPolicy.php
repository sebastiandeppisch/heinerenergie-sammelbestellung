<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\MapPointCategory;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

class MapPointCategoryPolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function view(User $user, MapPointCategory $category): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function create(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    /**
     * Categories inherited from an ancestor group can be used, but only mappers of the
     * owning group (or its ancestors) may change them.
     */
    public function update(User $user, MapPointCategory $category): bool
    {
        return $this->groupContext->isActingWithRole($user, $category->group, GroupRole::MAPPER);
    }

    public function delete(User $user, MapPointCategory $category): bool
    {
        return $this->groupContext->isActingWithRole($user, $category->group, GroupRole::MAPPER);
    }
}
