<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GroupRole;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Override;

/**
 * A role of a member. Rows need a membership in group_user and are deleted with it.
 *
 * @property int $group_id
 * @property int $user_id
 * @property GroupRole $role
 */
class GroupUserRole extends Pivot
{
    public $timestamps = false;

    protected $table = 'group_user_roles';

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'role' => GroupRole::class,
        ];
    }
}
