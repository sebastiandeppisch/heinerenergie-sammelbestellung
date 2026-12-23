<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FieldType;
use App\Enums\FormType;
use App\Enums\GroupRole;
use App\Models\Traits\HasUuid;
use Database\Factories\FormDefinitionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Override;

class FormDefinition extends Model
{
    /** @use HasFactory<FormDefinitionFactory> */
    use HasFactory;

    use HasUuid;

    protected $fillable = [
        'name',
        'description',
        'is_active',
        'group_id',
        'type',
        'success_message',
        'show_next_form_button',
        'next_form_button_text',
        'allowed_embed_domains',
        'requires_email_confirmation',
    ];

    protected $attributes = [
        'type' => 0,
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'show_next_form_button' => 'boolean',
        'requires_email_confirmation' => 'boolean',
        'type' => FormType::class,
        'allowed_embed_domains' => 'array',
    ];

    /**
     * @return HasMany<FormField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class)->orderBy('sort_order');
    }

    /**
     * Get the submissions for this form definition.
     *
     * @return HasMany<FormSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    #[Override]
    public function delete(): bool
    {
        $this->loadMissing('fields.options');

        return DB::transaction(function () {

            if ($this->adviceCreator) {
                $this->adviceCreator->delete();
            }

            if ($this->mapPointCreator) {
                $this->mapPointCreator->delete();
            }

            foreach ($this->fields as $field) {
                $field->options->each->delete();
                $field->delete();
            }

            // TODO handle submissions
            return parent::delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function getValidationRules(): array
    {
        $this->loadMissing(['fields', 'fields.options']);

        return $this->fields->reduce(
            fn (array $carry, FormField $field): array => array_merge($carry, $field->getValidationRules()),
            []
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getValidationAttributes(): array
    {
        return $this->fields->mapWithKeys(fn (FormField $field): array => [$field->uuid => $field->label])->toArray();
    }

    public function createSubmission(): FormSubmission
    {
        return $this->submissions()->create([
            'form_name' => $this->name,
            'form_description' => $this->description,
            'submitted_at' => now(),
            'group_id' => $this->group_id,
        ]);
    }

    /**
     * The field the confirmation mail is sent to, a confirmed form has exactly one.
     */
    public function emailField(): ?FormField
    {
        return $this->fields->firstWhere('type', FieldType::EMAIL);
    }

    /**
     * @return HasOne<FormDefinitionToAdvice, $this>
     */
    public function adviceCreator(): HasOne
    {
        return $this->hasOne(FormDefinitionToAdvice::class);
    }

    /**
     * @return HasOne<FormDefinitionToMapPoint, $this>
     */
    public function mapPointCreator(): HasOne
    {
        return $this->hasOne(FormDefinitionToMapPoint::class);
    }

    /**
     * A follow-up form adds to an existing point and is only reachable with the manage link of that point.
     */
    public function isMapPointFollowUp(): bool
    {
        return $this->mapPointCreator?->isUpdate() ?? false;
    }

    /**
     * The roles someone needs to manage a form with these targets and to see its submissions. Without a target, e.g. a
     * checklist, no area is responsible, so it stays with the admins.
     *
     * @return list<GroupRole>
     */
    public static function rolesForTargets(bool $createsAdvice, bool $createsMapPoint): array
    {
        $roles = [
            ...($createsAdvice ? [GroupRole::ADVISOR] : []),
            ...($createsMapPoint ? [GroupRole::MAPPER] : []),
        ];

        return $roles === [] ? [GroupRole::ADMIN] : $roles;
    }

    /**
     * @return list<GroupRole>
     */
    public function requiredRoles(): array
    {
        return self::rolesForTargets($this->adviceCreator !== null, $this->mapPointCreator !== null);
    }

    /**
     * The query counterpart of requiredRoles().
     *
     * @param  Builder<FormDefinition>  $query
     * @param  list<GroupRole>  $roles
     */
    #[Scope]
    protected function manageableWithRoles(Builder $query, array $roles): void
    {
        if (in_array(GroupRole::ADMIN, $roles, true)) {
            return;
        }

        $query->where(fn (Builder $query) => $query->has('adviceCreator')->orHas('mapPointCreator'));

        if (! in_array(GroupRole::ADVISOR, $roles, true)) {
            $query->doesntHave('adviceCreator');
        }

        if (! in_array(GroupRole::MAPPER, $roles, true)) {
            $query->doesntHave('mapPointCreator');
        }
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The map point category whose fields this definition holds, only set for FormType::MapPointFields.
     *
     * @return HasOne<MapPointCategory, $this>
     */
    public function mapPointCategory(): HasOne
    {
        return $this->hasOne(MapPointCategory::class);
    }

    /**
     * The map point characteristic whose fields this definition holds, only set for FormType::MapPointFields.
     *
     * @return HasOne<MapPointCharacteristic, $this>
     */
    public function mapPointCharacteristic(): HasOne
    {
        return $this->hasOne(MapPointCharacteristic::class);
    }

    /**
     * The category owning these map point fields, directly or through one of its characteristics. Changing the fields
     * follows the rights on this category.
     */
    public function mapPointFieldsCategory(): ?MapPointCategory
    {
        return $this->mapPointCategory ?? $this->mapPointCharacteristic?->category;
    }

    /**
     * @return HasMany<ChecklistEntry, $this>
     */
    public function checklistEntries(): HasMany
    {
        return $this->hasMany(ChecklistEntry::class);
    }
}
