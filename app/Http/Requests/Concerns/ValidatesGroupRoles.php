<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Enums\GroupRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ValidatesGroupRoles
{
    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    private function roleRules(): array
    {
        return [
            'roles' => ['present', 'array'],
            'roles.*' => [Rule::enum(GroupRole::class)],
        ];
    }

    /**
     * @return list<GroupRole>
     */
    public function roles(): array
    {
        return array_map(GroupRole::from(...), array_values($this->validated('roles')));
    }
}
