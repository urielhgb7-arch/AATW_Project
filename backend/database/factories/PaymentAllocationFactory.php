<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StudentFee;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentAllocationFactory extends Factory
{
    protected $model = PaymentAllocation::class;

    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'student_fee_id' => fn (array $attributes) => StudentFee::factory()->create([
                'enrollment_id' => Payment::findOrFail($attributes['payment_id'])->enrollment_id,
            ])->id,
            'amount' => fake()->numberBetween(1000, 20000),
        ];
    }
}
