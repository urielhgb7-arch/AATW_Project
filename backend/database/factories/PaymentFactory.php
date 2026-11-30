<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'uuid' => fake()->unique()->uuid(),
            'enrollment_id' => Enrollment::factory(),
            'method' => fake()->randomElement(['momo', 'cash', 'bank']),
            'amount' => fake()->numberBetween(5000, 100000),
            'status' => PaymentStatus::Initiated,
            'payer_phone' => fake()->numerify('+229########'),
            'provider_ref' => null,
            'paid_at' => null,
            'received_by' => null,
        ];
    }
}
