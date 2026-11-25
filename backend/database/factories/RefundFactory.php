<?php

namespace Database\Factories;

use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class RefundFactory extends Factory
{
    protected $model = Refund::class;

    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'amount' => fake()->numberBetween(1000, 10000),
            'reason' => fake()->sentence(),
            'status' => RefundStatus::Requested,
            'requested_by' => User::factory(),
            'approved_by' => null,
            'processed_at' => null,
            'provider_ref' => null,
        ];
    }
}
