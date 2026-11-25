<?php

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AuditLogFactory extends Factory
{
    protected $model = AuditLog::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'action' => fake()->randomElement(['created', 'updated', 'processed']),
            'subject_type' => Payment::class,
            'subject_id' => Payment::factory(),
            'old_values' => ['amount' => 1000],
            'new_values' => ['amount' => 2000],
        ];
    }
}
