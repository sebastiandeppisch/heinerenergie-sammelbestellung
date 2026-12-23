<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\MapPointCategory;
use App\Models\MapPointStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Statuses are managed by those who may change their category. Admins of sub initiatives can only assign them to points.
 */
class UpsertMapPointStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->category());
    }

    /**
     * Names are unique within a category, because an import finds statuses by their name.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $status = $this->route('map_point_status');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('map_point_statuses', 'name')
                    ->where('map_point_category_id', $this->category()->id)
                    ->ignore($status instanceof MapPointStatus ? $status->id : null),
            ],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_closed' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'color' => 'Farbe',
            'is_closed' => 'Abgeschlossen',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Diese Kategorie hat schon einen Status mit diesem Namen.',
            'color.regex' => 'Die Farbe muss als Hex-Wert wie #2e7d32 angegeben werden.',
        ];
    }

    private function category(): MapPointCategory
    {
        $status = $this->route('map_point_status');

        if ($status instanceof MapPointStatus) {
            return $status->category;
        }

        $category = $this->route('mappoint_category');

        if (! $category instanceof MapPointCategory) {
            abort(404);
        }

        return $category;
    }

    /**
     * @return array{name: string, color: string|null, is_closed: bool}
     */
    public function getData(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'color' => $this->validated('color'),
            'is_closed' => $this->boolean('is_closed'),
        ];
    }
}
