<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesGroupRoles;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGroupUserRequest extends FormRequest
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
        return $this->roleRules();
    }
}
