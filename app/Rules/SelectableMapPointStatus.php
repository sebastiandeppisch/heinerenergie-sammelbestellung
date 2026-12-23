<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\MapPointStatus;
use App\ValueObjects\MapPointCategoryTree;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * The uuid of a status that points of all the given categories can have.
 */
readonly class SelectableMapPointStatus implements ValidationRule
{
    /**
     * @param  array<int, int|null>  $categoryIds  null stands for points without category, which have no status
     */
    public function __construct(
        private array $categoryIds,
        private MapPointCategoryTree $tree,
        private string $message = 'Dieser Status ist für die gewählte Kategorie nicht verfügbar.',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $status = is_string($value) && Str::isUuid($value) ? MapPointStatus::where('uuid', $value)->first() : null;

        if ($status === null || array_any($this->categoryIds, fn (?int $categoryId): bool => ! $status->isSelectableFor($categoryId, $this->tree))) {
            $fail($this->message);
        }
    }
}
