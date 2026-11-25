<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

class SchoolClassFactory extends Factory
{
    protected $model = SchoolClass::class;

    public function definition(): array
    {
        $level = fake()->randomElement(['6e', '5e', '4e', '3e', '2de', '1re', 'Terminale']);

        return [
            'academic_year_id' => AcademicYear::factory(),
            'name' => $level.' '.fake()->randomLetter(),
            'level' => $level,
            'capacity' => fake()->numberBetween(30, 60),
        ];
    }
}
