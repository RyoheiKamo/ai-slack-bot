<?php

namespace Database\Factories;

use App\Models\SlackUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SlackUser>
 */
class SlackUserFactory extends Factory
{
    public function definition(): array
    {
        $firstUsedAt = fake()
            ->dateTimeBetween('-30 days', '-1 day');

        $lastUsedAt = fake()
            ->dateTimeBetween($firstUsedAt, 'now');

        return [
            'slack_user_id' => 'U'.fake()->unique()->numerify('########'),
            'display_name' => fake()->userName(),
            'real_name' => fake()->name(),
            'first_used_at' => $firstUsedAt,
            'last_used_at' => $lastUsedAt,
        ];
    }
}
