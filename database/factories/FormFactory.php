<?php

namespace Database\Factories;

use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Form>
 */
class FormFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->sentence(3),
        ];
    }

    public function archived(): static
    {
        return $this->state(['status' => FormStatus::Archive]);
    }

    public function submitOnce(): static
    {
        return $this->state(['submit_once' => true]);
    }

    public function withWebhook(string $url = 'https://crm.example.com/hook'): static
    {
        return $this->state(['webhook_url' => $url]);
    }
}
