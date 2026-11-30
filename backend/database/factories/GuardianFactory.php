<?php

namespace Database\Factories;

use App\Models\Guardian;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class GuardianFactory extends Factory
{
    protected $model = Guardian::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'guardian']),
            'full_name' => fake()->name(),
            'phone_momo' => fake()->unique()->numerify('+229########'),
            'email' => fake()->safeEmail(),
        ];
    }
}
