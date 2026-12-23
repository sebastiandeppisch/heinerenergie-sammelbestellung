<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MapPointCategory;
use App\Models\MapPointStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MapPointStatus>
 */
class MapPointStatusFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'map_point_category_id' => MapPointCategory::factory(),
            'name' => $this->faker->unique()->words(2, true),
            'color' => $this->faker->optional()->hexColor(),
            'is_closed' => false,
            'sort_order' => 0,
        ];
    }

    public function closed(): static
    {
        return $this->state(['is_closed' => true]);
    }

    /**
     * New points of the category get this status.
     */
    public function asDefault(): static
    {
        return $this->afterCreating(fn (MapPointStatus $status) => $status->category->update(['default_status_id' => $status->id]));
    }
}
