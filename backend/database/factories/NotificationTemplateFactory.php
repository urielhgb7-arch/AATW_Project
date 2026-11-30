<?php

namespace Database\Factories;

use App\Models\NotificationTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class NotificationTemplateFactory extends Factory
{
    protected $model = NotificationTemplate::class;

    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'channel' => fake()->randomElement(['sms', 'email', 'in_app']),
            'subject' => fake()->sentence(4),
            'body' => fake()->paragraph(),
        ];
    }
}
