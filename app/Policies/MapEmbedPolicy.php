<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\MapEmbed;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

class MapEmbedPolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function view(User $user, MapEmbed $mapEmbed): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function create(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function update(User $user, MapEmbed $mapEmbed): bool
    {
        return $this->groupContext->isActingWithRole($user, $mapEmbed->group, GroupRole::MAPPER);
    }

    public function delete(User $user, MapEmbed $mapEmbed): bool
    {
        return $this->groupContext->isActingWithRole($user, $mapEmbed->group, GroupRole::MAPPER);
    }
}
