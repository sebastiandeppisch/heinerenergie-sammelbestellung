<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasUuid;
use App\Services\MapPointStatusService;
use App\ValueObjects\MapPointCategoryTree;
use Database\Factories\MapPointStatusFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Override;

/**
 * A step in the life cycle of points, e.g. "Geplant" or "Stillgelegt". It belongs to one category and applies to the
 * points of that category and of all sub categories without own statuses, see MapPointCategoryTree::statusesCategoryId().
 *
 * @property int $id
 * @property string $uuid
 * @property int $map_point_category_id
 * @property string $name
 * @property string|null $color
 * @property bool $is_closed
 * @property int $sort_order
 */
class MapPointStatus extends Model
{
    /** @use HasFactory<MapPointStatusFactory> */
    use HasFactory;

    use HasUuid;

    protected $fillable = [
        'map_point_category_id',
        'name',
        'color',
        'is_closed',
        'sort_order',
    ];

    protected $casts = [
        'map_point_category_id' => 'integer',
        'is_closed' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * @return BelongsTo<MapPointCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MapPointCategory::class, 'map_point_category_id');
    }

    /**
     * @return HasMany<MapPoint, $this>
     */
    public function mapPoints(): HasMany
    {
        return $this->hasMany(MapPoint::class);
    }

    /**
     * The statuses points of the category can have: its own, or else those of its nearest ancestor with statuses.
     *
     * @return Builder<MapPointStatus>
     */
    public static function selectableFor(?int $categoryId, ?MapPointCategoryTree $tree = null): Builder
    {
        $statusesCategoryId = $categoryId === null ? null : ($tree ?? MapPointCategory::tree())->statusesCategoryId($categoryId);

        return self::query()->where('map_point_category_id', $statusesCategoryId)->orderBy('sort_order')->orderBy('id');
    }

    public function isSelectableFor(?int $categoryId, ?MapPointCategoryTree $tree = null): bool
    {
        return $categoryId !== null
            && $this->map_point_category_id === ($tree ?? MapPointCategory::tree())->statusesCategoryId($categoryId);
    }

    /**
     * Points with this status get the default of their category. Without its last status, the category inherits statuses.
     */
    #[Override]
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            $treeBefore = MapPointCategory::tree();
            $categoryIds = $treeBefore->subtreeIds([$this->map_point_category_id]);
            $pointIds = $this->mapPoints()->pluck('id');

            $isDeleted = parent::delete();

            $statusService = app(MapPointStatusService::class);
            $statusService->resetToDefault($categoryIds, $pointIds);
            $statusService->resetWhereStatusesChanged($treeBefore, $categoryIds);

            return $isDeleted;
        });
    }
}
