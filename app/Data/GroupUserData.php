<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\GroupRole;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class GroupUserData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        /** @var Collection<int, GroupRole> */
        public Collection $roles,
        public bool $is_active,
    ) {}
}
