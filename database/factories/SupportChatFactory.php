<?php

namespace Database\Factories;

use App\Models\SupportChannel;
use App\Models\SupportChat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportChat>
 */
class SupportChatFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $userId = fake()->unique()->numberBetween(1_000_000, 9_999_999_999);

        return [
            'support_channel_id' => SupportChannel::factory(),
            'chat_id' => $userId,
            'messenger_user_id' => $userId,
            'name' => fake()->name(),
            'username' => fake()->userName(),
        ];
    }
}
