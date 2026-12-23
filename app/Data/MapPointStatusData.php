<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\MapPointStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class MapPointStatusData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $color,
        /** The life of the point is over, e.g. a finished project. The public map mutes such points. */
        public bool $is_closed,
        public string $category_id,
        public string $category_name,
        /** Only set where statuses are managed. */
        public ?int $map_points_count = null,
    ) {}

    /**
     * Needs the relation category.
     */
    public static function fromModel(MapPointStatus $status): self
    {
        return new self(
            id: $status->uuid,
            name: $status->name,
            color: $status->color,
            is_closed: $status->is_closed,
            category_id: $status->category->uuid,
            category_name: $status->category->name,
            map_points_count: $status->hasAttribute('map_points_count') ? $status->map_points_count : null,
        );
    }
}
