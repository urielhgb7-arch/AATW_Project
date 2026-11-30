<?php

namespace Database\Factories;

use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

class GuardianStudentFactory extends Factory
{
    protected $model = GuardianStudent::class;

    public function definition(): array
    {
        return [
            'guardian_id' => Guardian::factory(),
            'student_id' => Student::factory(),
            'relationship' => fake()->randomElement(['father', 'mother', 'tutor']),
            'is_payer' => false,
        ];
    }

    public function payer(): static
    {
        return $this->state(fn (array $attributes) => ['is_payer' => true]);
    }
}
