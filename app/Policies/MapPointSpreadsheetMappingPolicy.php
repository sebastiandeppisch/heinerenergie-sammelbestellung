<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\GroupRole;
use App\Models\MapPointSpreadsheetMapping;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

class MapPointSpreadsheetMappingPolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function update(User $user, MapPointSpreadsheetMapping $mapping): bool
    {
        return $this->groupContext->isActingWithRole($user, $mapping->group, GroupRole::MAPPER);
    }

    public function delete(User $user, MapPointSpreadsheetMapping $mapping): bool
    {
        return $this->groupContext->isActingWithRole($user, $mapping->group, GroupRole::MAPPER);
    }
}
