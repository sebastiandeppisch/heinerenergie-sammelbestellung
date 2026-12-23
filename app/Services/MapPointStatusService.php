<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\MapPointStatusData;
use App\Models\MapPoint;
use App\Models\MapPointCategory;
use App\Models\MapPointStatus;
use App\ValueObjects\MapPointCategoryTree;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Keeps the statuses of points consistent with their categories, and tells forms which statuses each category offers.
 */
class MapPointStatusService
{
    /**
     * Every status belongs to one category. So once a category offers the statuses of another one than before, no
     * former status fits and all of its points get the new default.
     *
     * @param  array<int, int>  $categoryIds
     */
    public function resetWhereStatusesChanged(MapPointCategoryTree $before, array $categoryIds): void
    {
        $after = MapPointCategory::tree();

        $this->resetToDefault(array_filter(
            $categoryIds,
            fn (int $categoryId): bool => $before->statusesCategoryId($categoryId) !== $after->statusesCategoryId($categoryId),
        ));
    }

    /**
     * @param  array<int, int>  $categoryIds
     * @param  Collection<int, int>|null  $onlyPointIds
     */
    public function resetToDefault(array $categoryIds, ?Collection $onlyPointIds = null): void
    {
        $tree = MapPointCategory::tree();

        foreach ($categoryIds as $categoryId) {
            $attributes = ['map_point_status_id' => $tree->defaultStatusId($categoryId)];

            if ($onlyPointIds === null) {
                MapPoint::where('category_id', $categoryId)->update($attributes);

                continue;
            }

            // Databases limit the number of values in a query.
            foreach ($onlyPointIds->chunk(1000) as $pointIds) {
                MapPoint::where('category_id', $categoryId)->whereIn('id', $pointIds)->update($attributes);
            }
        }
    }

    /**
     * The statuses the categories offer, which ones points of each category can have, and the default of each category.
     *
     * @param  EloquentCollection<int, MapPointCategory>  $categories
     * @return array{statuses: array<int, MapPointStatusData>, statusIdsByCategory: array<string, array<int, string>>, defaultStatusIdByCategory: array<string, string|null>}
     */
    public function statusProps(EloquentCollection $categories, MapPointCategoryTree $tree): array
    {
        $statuses = MapPointStatus::query()
            ->whereIn('id', $categories->flatMap(fn (MapPointCategory $category): array => $tree->statusIds($category->id))->unique())
            ->with('category')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $uuids = $statuses->pluck('uuid', 'id');

        return [
            'statuses' => $statuses->map(MapPointStatusData::fromModel(...))->all(),
            'statusIdsByCategory' => $categories->mapWithKeys(fn (MapPointCategory $category): array => [
                $category->uuid => $uuids->only($tree->statusIds($category->id))->values()->all(),
            ])->all(),
            'defaultStatusIdByCategory' => $categories->mapWithKeys(fn (MapPointCategory $category): array => [
                $category->uuid => $uuids->get($tree->defaultStatusId($category->id)),
            ])->all(),
        ];
    }
}
