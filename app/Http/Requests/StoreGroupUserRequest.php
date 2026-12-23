<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesGroupRoles;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Override;

class StoreGroupUserRequest extends FormRequest
{
    use ValidatesGroupRoles;

    public function authorize(): bool
    {
        return $this->user()->can('manageUsers', $this->route('group'));
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $group = $this->route('group');

        return [
            'id' => [
                'required',
                'exists:users,id',
                function ($attribute, $value, $fail) use ($group): void {
                    if ($group->users()->where('users.id', $value)->exists()) {
                        $fail('Der:die Berater:in ist bereits in dieser Initiative');
                    }
                },
            ],
            ...$this->roleRules(),
        ];
    }

    #[Override]
    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => User::where('uuid', $this->input('id'))->value('id'),
        ]);
    }
}
