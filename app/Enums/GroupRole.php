<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a member may do in a group and its subgroups. A member can have several roles, admin includes all others.
 */
#[TypeScript]
enum GroupRole: string
{
    case ADMIN = 'admin';

    /** Advices and everything that belongs to them. */
    case ADVISOR = 'advisor';

    /** Map points, their categories, embeds and contact data. */
    case MAPPER = 'mapper';

    /**
     * The stored roles that grant this role.
     *
     * @return list<self>
     */
    public function grantedBy(): array
    {
        return $this === self::ADMIN ? [self::ADMIN] : [self::ADMIN, $this];
    }
}
