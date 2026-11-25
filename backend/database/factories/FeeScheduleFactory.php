<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use Illuminate\Database\Eloquent\Factories\Factory;

class FeeScheduleFactory extends Factory
{
    protected $model = FeeSchedule::class;

    public function definition(): array
    {
        return [
            'fee_type_id' => FeeType::factory(),
            'level' => fake()->randomElement(['6e', '5e', '4e', '3e', '2de', '1re', 'Terminale']),
            'academic_year_id' => AcademicYear::factory(),
            'amount' => fake()->numberBetween(5000, 200000),
        ];
    }
}
