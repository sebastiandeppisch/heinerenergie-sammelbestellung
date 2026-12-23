<?php

declare(strict_types=1);

namespace App\Context;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;

interface GroupContextContract
{
    public function getCurrentGroup(): ?Group;

    public function isActingAsSystemAdmin(User $user): bool;

    // is acting as a group admin methods
    public function isActingAsDirectAdmin(User $user, Group $group): bool;

    public function isActingAsTransitiveAdmin(User $user, Group $group): bool;

    public function isActingAsAncestorAdmin(User $user, Group $group): bool;

    // is acting as a group member methods

    public function isActingAsDirectMember(User $user, Group $group): bool;

    public function isActingAsTransitiveMember(User $user, Group $group): bool;

    public function isActingAsAncestorMember(User $user, Group $group): bool;

    // is acting as a group member or admin

    public function isActingAsDirectMemberOrAdmin(User $user, Group $group): bool;

    public function isActingAsTransitiveMemberOrAdmin(User $user, Group $group): bool;

    public function isActingAsAncestorMemberOrAdmin(User $user, Group $group): bool;

    // is acting with a role

    /**
     * Whether the user has the role in this very group. Admin rights that come from the context are not considered.
     */
    public function isActingWithDirectRole(User $user, Group $group, GroupRole $role): bool;

    /**
     * A role applies to its group and all subgroups. Admins of the group and system admins have every role.
     */
    public function isActingWithRole(User $user, Group $group, GroupRole $role): bool;

    /**
     * Whether the user has the role in any group they are acting in, for areas that do not belong to one group.
     */
    public function isActingWithRoleAnywhere(User $user, GroupRole $role): bool;

    /**
     * All roles that apply in the current group. System admins have every role, with or without a group.
     *
     * @return list<GroupRole>
     */
    public function rolesInCurrentGroup(User $user): array;
}
