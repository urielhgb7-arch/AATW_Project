<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'class_id' => fn (array $attributes) => SchoolClass::factory()->create([
                'academic_year_id' => $attributes['academic_year_id'],
            ])->id,
            'status' => 'pending',
            'discount_amount' => 0,
            'enrolled_at' => now(),
        ];
    }
}
