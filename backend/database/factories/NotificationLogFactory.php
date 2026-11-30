<?php

namespace Database\Factories;

use App\Models\Guardian;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class NotificationLogFactory extends Factory
{
    protected $model = NotificationLog::class;

    public function definition(): array
    {
        return [
            'guardian_id' => Guardian::factory(),
            'template_key' => fn () => NotificationTemplate::factory()->create()->key,
            'channel' => fake()->randomElement(['sms', 'email', 'in_app']),
            'status' => fake()->randomElement(['queued', 'sent', 'failed']),
            'sent_at' => now(),
            'error' => null,
        ];
    }
}
