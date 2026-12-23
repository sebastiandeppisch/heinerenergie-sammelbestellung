<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SelectsMapPoints;
use App\Models\MapPointCategory;
use App\Models\MapPointStatus;
use App\Rules\SelectableMapPointStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMapPointsStatusRequest extends FormRequest
{
    use SelectsMapPoints;

    public function authorize(): bool
    {
        return $this->userMayForAllMapPoints('update');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->selectedMapPointRules(),
            'status_id' => ['present', 'nullable', new SelectableMapPointStatus(
                $this->mapPoints()->pluck('category_id')->unique()->all(),
                MapPointCategory::tree(),
                'Dieser Status ist nicht für die Kategorien aller ausgewählten Punkte verfügbar.',
            )],
        ];
    }

    public function status(): ?MapPointStatus
    {
        $uuid = $this->validated('status_id');

        return $uuid === null ? null : MapPointStatus::where('uuid', $uuid)->firstOrFail();
    }
}
