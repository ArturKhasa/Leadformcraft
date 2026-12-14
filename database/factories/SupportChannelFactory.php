<?php

namespace Database\Factories;

use App\Models\MaxBot;
use App\Models\SupportChannel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportChannel>
 */
class SupportChannelFactory extends Factory
{
    /**
     * Канал, готовый принимать обращения: чат операторов уже привязан.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'max_bot_id' => MaxBot::factory(),
            'webhook_secret' => fake()->regexify('[A-Za-z0-9]{48}'),
            'operator_chat_id' => -fake()->unique()->numberBetween(1_000_000_000, 9_999_999_999),
        ];
    }

    /** Канал сразу после подключения: ждёт, когда оператор привяжет чат кодом. */
    public function awaitingOperators(string $code = 'AB12CD34'): static
    {
        return $this->state(['operator_chat_id' => null, 'link_code' => $code]);
    }
}
