<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\InstallmentPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

class InstallmentPlanFactory extends Factory
{
    protected $model = InstallmentPlan::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'level' => fake()->randomElement(['6e', '5e', '4e', '3e', '2de', '1re', 'Terminale']),
            'rank' => fake()->numberBetween(1, 3),
            'percentage' => fake()->randomElement(['50.00', '30.00', '20.00', '33.33', '33.34', '0.01']),
            'due_date' => fake()->dateTimeBetween('now', '+9 months')->format('Y-m-d'),
        ];
    }
}
