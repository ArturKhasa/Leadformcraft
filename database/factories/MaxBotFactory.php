<?php

namespace Database\Factories;

use App\Models\MaxBot;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaxBot>
 */
class MaxBotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'max_user_id' => fake()->unique()->numberBetween(1_000_000, 9_999_999_999),
            'username' => 'id'.fake()->unique()->numerify('############').'_bot',
            'name' => fake()->company(),
            'token' => fake()->regexify('[A-Za-z0-9_-]{60}'),
        ];
    }
}
