<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasMapPointFields;
use App\Models\Traits\HasUuid;
use App\Services\MapPointStatusService;
use App\ValueObjects\MapPointCategoryTree;
use Database\Factories\MapPointCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Override;

/**
 * @property int $group_id
 * @property int|null $parent_id
 * @property int|null $form_definition_id
 * @property int|null $default_status_id
 */
class MapPointCategory extends Model
{
    /** @use HasFactory<MapPointCategoryFactory> */
    use HasFactory;

    use HasMapPointFields;
    use HasUuid;

    protected $fillable = [
        'group_id',
        'parent_id',
        'name',
        'image_path',
        'default_status_id',
    ];

    protected $casts = [
        'default_status_id' => 'integer',
    ];

    /**
     * @return HasMany<MapPoint, $this>
     */
    public function mapPoints(): HasMany
    {
        return $this->hasMany(MapPoint::class, 'category_id');
    }

    /**
     * @return BelongsTo<MapPointCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(MapPointCategory::class, 'parent_id');
    }

    /**
     * @return HasMany<MapPointCategory, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(MapPointCategory::class, 'parent_id');
    }

    /**
     * @return BelongsToMany<MapEmbed, $this>
     */
    public function mapEmbeds(): BelongsToMany
    {
        return $this->belongsToMany(MapEmbed::class);
    }

    /**
     * The characteristics points of this category and of its sub categories can have.
     *
     * @return HasMany<MapPointCharacteristic, $this>
     */
    public function characteristics(): HasMany
    {
        return $this->hasMany(MapPointCharacteristic::class)->orderBy('sort_order');
    }

    /**
     * The own statuses. Without any, the category has those of its nearest ancestor, see MapPointStatus::selectableFor().
     *
     * @return HasMany<MapPointStatus, $this>
     */
    public function statuses(): HasMany
    {
        return $this->hasMany(MapPointStatus::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return BelongsTo<MapPointStatus, $this>
     */
    public function defaultStatus(): BelongsTo
    {
        return $this->belongsTo(MapPointStatus::class, 'default_status_id');
    }

    protected function formDefinitionName(): string
    {
        return 'Felder der Kategorie '.$this->name;
    }

    protected function fieldsGroupId(): int
    {
        return $this->group_id;
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * Categories are shared down the hierarchy: a group may use its own
     * categories and the ones of all its ancestors.
     *
     * @param  Builder<MapPointCategory>  $query
     */
    #[Scope]
    protected function usableInGroup(Builder $query, Group $group): void
    {
        $query->whereIn('group_id', $group->getHierarchyIds());
    }

    /**
     * Loads the categories of all groups as tree. That is fine because there are only few categories.
     */
    public static function tree(): MapPointCategoryTree
    {
        $categories = self::query()->get(['id', 'uuid', 'parent_id', 'image_path', 'form_definition_id', 'default_status_id']);
        $formDefinitionIdsWithFields = FormField::query()
            ->whereIn('form_definition_id', $categories->pluck('form_definition_id')->filter())
            ->distinct()
            ->pluck('form_definition_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $statusIdsByCategoryId = MapPointStatus::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'map_point_category_id'])
            ->groupBy('map_point_category_id')
            ->map(fn (Collection $statuses): array => $statuses->modelKeys())
            ->all();

        return MapPointCategoryTree::fromCategories($categories, $formDefinitionIdsWithFields, $statusIdsByCategoryId);
    }

    /**
     * The ids of all fields shown on the public map. Loaded at once, because there are only few categories.
     *
     * @return array<int, int>
     */
    public static function publicFieldIds(): array
    {
        return DB::table('map_point_public_fields')->pluck('form_field_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function isUsableInGroup(Group $group): bool
    {
        return in_array($this->group_id, $group->getHierarchyIds(), true);
    }

    /**
     * The map of a group shows the points of the group and its descendants. A category can
     * therefore appear on it when it belongs to the group, an ancestor or a descendant.
     */
    public function isAvailableOnMapOfGroup(Group $group): bool
    {
        return in_array($this->group_id, [...$group->getHierarchyIds(), ...$group->getSubtreeIds()], true);
    }

    /**
     * Sub categories and points move up to the parent, so nothing is lost. The category's own fields and
     * characteristics are deleted, their values stay on the points as former values. The parent's group is
     * an ancestor of this category's group, so they may still use it. Embeds showing this category
     * keep showing its sub categories. Points whose status was one of this category get the default of the category they have then.
     */
    #[Override]
    public function delete(): ?bool
    {
        $isDeleted = DB::transaction(function (): ?bool {
            $childIds = $this->children()->pluck('id')->all();
            $treeBefore = self::tree();

            foreach ($this->mapEmbeds as $mapEmbed) {
                $mapEmbed->mapPointCategories()->syncWithoutDetaching($childIds);
            }

            $this->children()->update(['parent_id' => $this->parent_id]);
            $this->mapPoints()->update([
                'category_id' => $this->parent_id,
                // Inherited statuses are those of the parent, so only points with own statuses of this category need another one.
                ...($treeBefore->statusesCategoryId($this->id) === $this->id
                    ? ['map_point_status_id' => $this->parent_id === null ? null : $treeBefore->defaultStatusId($this->parent_id)]
                    : []),
            ]);

            // Forms create their points in the parent from now on, like the points of this category moved there.
            FormDefinitionToMapPoint::where('map_point_category_id', $this->id)->update(['map_point_category_id' => $this->parent_id]);
            FormDefinitionToMapPointSubcategory::where('map_point_category_id', $this->id)->delete();

            // The points moved to the parent, where these characteristics can not be chosen.
            $this->characteristics()->get()->each->delete();
            $this->statuses()->delete();

            $formDefinition = $this->formDefinition;
            $isDeleted = parent::delete();

            // Values of the deleted fields stay on the points as former values.
            $formDefinition?->delete();

            app(MapPointStatusService::class)->resetWhereStatusesChanged($treeBefore, $treeBefore->descendantIds($this->id));

            return $isDeleted;
        });

        if ($this->image_path) {
            Storage::disk('public')->delete($this->image_path);
        }

        return $isDeleted;
    }
}
