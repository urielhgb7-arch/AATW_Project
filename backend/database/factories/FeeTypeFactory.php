<?php

namespace Database\Factories;

use App\Models\FeeType;
use Illuminate\Database\Eloquent\Factories\Factory;

class FeeTypeFactory extends Factory
{
    protected $model = FeeType::class;

    public function definition(): array
    {
        return [
            'code' => 'FT-'.fake()->unique()->numerify('###'),
            'label' => fake()->randomElement(['Inscription', 'Scolarité', 'Assurance', 'Examens', 'Cantine', 'Transport']),
            'kind' => fake()->randomElement(['registration', 'tuition', 'general']),
            'is_mandatory' => fake()->boolean(70),
        ];
    }
}
