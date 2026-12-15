<?php

namespace Database\Factories;

use App\Models\Screen;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Screen> */
class ScreenFactory extends Factory
{
    protected $model = Screen::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'location' => fake()->city(),
            'resolution_width' => 1920,
            'resolution_height' => 1080,
            'orientation' => 'landscape',
            'is_active' => true,
        ];
    }

    public function portrait(): static
    {
        return $this->state(fn (): array => ['resolution_width' => 1080, 'resolution_height' => 1920, 'orientation' => 'portrait']);
    }
}
