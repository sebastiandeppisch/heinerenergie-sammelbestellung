<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\FormType;
use App\Enums\GroupRole;
use App\Models\FormDefinition;
use App\Models\Group;
use App\Models\User;
use App\Policies\Concerns\GroupContextHelper;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * The targets of a form decide which roles it needs, see FormDefinition::requiredRoles().
 */
class FormDefinitionPolicy
{
    use GroupContextHelper;
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->hasRoleInCurrentGroup($user, GroupRole::ADVISOR) || $this->hasRoleInCurrentGroup($user, GroupRole::MAPPER);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Whether a form with these required roles may be saved in the group.
     *
     * @param  list<GroupRole>  $requiredRoles
     */
    public function saveInGroup(User $user, Group $group, array $requiredRoles): bool
    {
        return array_all($requiredRoles, fn (GroupRole $role): bool => $this->groupContext->isActingWithRole($user, $group, $role));
    }

    /**
     * Fields of a map point category or characteristic follow the rights on the category.
     */
    public function update(User $user, FormDefinition $formDefinition): bool
    {
        if ($formDefinition->type === FormType::MapPointFields) {
            $category = $formDefinition->mapPointFieldsCategory();

            return $category !== null && $user->can('update', $category);
        }

        return $this->saveInGroup($user, $formDefinition->group, $formDefinition->requiredRoles());
    }

    public function delete(User $user, FormDefinition $formDefinition): bool
    {
        return $this->update($user, $formDefinition);
    }
}
