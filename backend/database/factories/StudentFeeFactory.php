<?php

namespace Database\Factories;

use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\StudentFee;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudentFeeFactory extends Factory
{
    protected $model = StudentFee::class;

    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),
            'fee_type_id' => FeeType::factory(),
            'installment_rank' => fake()->numberBetween(1, 3),
            'amount_due' => fake()->numberBetween(5000, 100000),
            'amount_paid' => 0,
            'due_date' => fake()->dateTimeBetween('now', '+9 months')->format('Y-m-d'),
            'status' => StudentFeeStatus::Pending,
        ];
    }
}
