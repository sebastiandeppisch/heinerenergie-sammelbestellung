<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdviceStatusResult;
use App\Enums\GroupRole;
use App\Models\Traits\HasUuid;
use App\ValueObjects\Polygon;
use Database\Factories\GroupFactory;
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
 * @property AdviceStatusGroup $pivot
 * @property-read Polygon|null $consulting_area
 * @property-write Polygon|array<mixed>|null $consulting_area
 * @property array<int, string>|null $consulting_area_postal_codes
 */
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    use HasUuid;

    protected $fillable = [
        'name',
        'description',
        'url',
        'dashboard_info',
        'new_advice_mail',
        'logo_path',
        'marker_path',
        'parent_id',
        'accepts_transfers',
        'nextcloud_search_path',
        'nextcloud_group_name',
        'primary_hue',
        'primary_lightness',
        'primary_chroma',
    ];

    protected $casts = [
        'consulting_area' => Polygon::class,
        'consulting_area_postal_codes' => 'array',
        'accepts_transfers' => 'boolean',
    ];

    /**
     * Get the users that belong to this group
     *
     * @return BelongsToMany<User, $this, GroupUser>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withTimestamps()
            ->using(GroupUser::class);
    }

    /**
     * Get the admins of this group
     *
     * @return BelongsToMany<User, $this, GroupUserRole>
     */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_user_roles')
            ->wherePivot('role', GroupRole::ADMIN->value)
            ->using(GroupUserRole::class);
    }

    /**
     * @return HasMany<GroupUserRole, $this>
     */
    public function userRoles(): HasMany
    {
        return $this->hasMany(GroupUserRole::class);
    }

    /**
     * The members of this group with the given role, admins included. Roles in ancestor groups do not count.
     *
     * @return Builder<User>
     */
    public function usersWithRole(GroupRole $role): Builder
    {
        return User::query()->whereHas('groupRoles', fn (Builder $query) => $query
            ->where('group_id', $this->id)
            ->whereIn('role', $role->grantedBy()));
    }

    public function addMember(User $user, GroupRole ...$roles): void
    {
        DB::transaction(function () use ($user, $roles): void {
            $this->users()->syncWithoutDetaching([$user->id]);
            $this->setRoles($user, ...$roles);
        });
    }

    /**
     * Replaces the roles of a member. Admin includes the others, so it is stored alone.
     */
    public function setRoles(User $user, GroupRole ...$roles): void
    {
        $values = in_array(GroupRole::ADMIN, $roles, true)
            ? [GroupRole::ADMIN->value]
            : array_values(array_unique(array_column($roles, 'value')));

        DB::transaction(function () use ($user, $values): void {
            GroupUserRole::where('group_id', $this->id)->where('user_id', $user->id)->delete();
            GroupUserRole::insert(array_map(fn (string $role): array => [
                'group_id' => $this->id,
                'user_id' => $user->id,
                'role' => $role,
            ], $values));
        });
    }

    /**
     * Get the parent group
     *
     * @return BelongsTo<Group, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'parent_id');
    }

    /**
     * Get the child groups
     *
     * @return HasMany<Group, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Group::class, 'parent_id');
    }

    /**
     * Get all advices belonging to this group
     *
     * @return HasMany<Advice, $this>
     */
    public function advices(): HasMany
    {
        return $this->hasMany(Advice::class);
    }

    /**
     * @return HasMany<MapPoint, $this>
     */
    public function mapPoints(): HasMany
    {
        return $this->hasMany(MapPoint::class);
    }

    /**
     * @return HasMany<MapPointCategory, $this>
     */
    public function mapPointCategories(): HasMany
    {
        return $this->hasMany(MapPointCategory::class);
    }

    /**
     * @return HasMany<MapEmbed, $this>
     */
    public function mapEmbeds(): HasMany
    {
        return $this->hasMany(MapEmbed::class);
    }

    /**
     * Check if this group is a main group (no parent)
     */
    public function isMainGroup(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * Get all ancestor groups
     *
     * @return Collection<int, Group>
     */
    public function ancestors(): Collection
    {
        /** @var Collection<int, Group> $ancestors */
        $ancestors = new Collection;
        $this->loadMissing('parent');
        $current = $this->parent;

        while ($current !== null) {
            $current->loadMissing('parent');
            $ancestors->push($current);
            $current = $current->parent;
        }

        return $ancestors;
    }

    /**
     * Get all descendant groups
     *
     * @return Collection<int, Group>
     */
    public function descendants(): Collection
    {
        /** @var Collection<int, Group> $descendants */
        $descendants = new Collection;
        $queue = $this->children()->get();

        while ($queue->isNotEmpty()) {
            $current = $queue->shift();
            $descendants->push($current);
            $queue = $queue->merge($current->children()->get());
        }

        return $descendants;
    }

    public function getFullLogoPathAttribute(): ?string
    {
        if ($this->logo_path && str_starts_with($this->logo_path, 'http')) {
            return $this->logo_path;
        }

        return $this->logo_path ? public_storage_url($this->logo_path) : null;
    }

    public function getFullMarkerPathAttribute(): ?string
    {
        if ($this->marker_path && str_starts_with($this->marker_path, 'http')) {
            return $this->marker_path;
        }

        return $this->marker_path ? public_storage_url($this->marker_path) : null;
    }

    #[Override]
    public function delete(): ?bool
    {
        if ($this->logo_path) {
            Storage::disk('public')->delete($this->logo_path);
        }

        if ($this->marker_path) {
            Storage::disk('public')->delete($this->marker_path);
        }

        return parent::delete();
    }

    #[Override]
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accepts_transfers' => 'boolean',
            'primary_hue' => 'float',
            'primary_lightness' => 'float',
            'primary_chroma' => 'float',
        ];
    }

    /**
     * The ids of this group and all of its descendants.
     *
     * @return array<int, int>
     */
    public function getSubtreeIds(): array
    {
        return [$this->id, ...$this->descendants()->pluck('id')->all()];
    }

    /**
     * The ids of this group and all of its ancestors.
     *
     * @return array<int, int>
     */
    public function getHierarchyIds(): array
    {
        $ids = [$this->id];
        $current = $this;

        while ($current->parent_id) {
            $current = $current->parent;
            $ids[] = $current->id;
        }

        return $ids;
    }

    /**
     * @return BelongsToMany<AdviceStatus, $this, AdviceStatusGroup>
     */
    public function usableStatuses(): BelongsToMany
    {
        return $this->belongsToMany(AdviceStatus::class)->withPivot('visible_in_group')->using(AdviceStatusGroup::class);
    }

    /**
     * @return HasMany<AdviceStatus, $this>
     */
    public function ownStatuses(): HasMany
    {
        return $this->hasMany(AdviceStatus::class);
    }

    /**
     * Creates one status per result, so a new group can be used right away.
     * Finer grained statuses can be defined by the group later on.
     */
    public function createDefaultStatuses(): void
    {
        foreach (AdviceStatusResult::cases() as $result) {
            $this->ownStatuses()->create([
                'name' => $result->defaultStatusName(),
                'result' => $result,
            ]);
        }
    }

    public function isLeaf(): bool
    {
        return $this->children()->count() === 0;
    }
}
