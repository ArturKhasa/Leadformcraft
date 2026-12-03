<?php

namespace Database\Factories;

use App\Enums\LeadStatus;
use App\Models\Form;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_id' => Form::factory(),
            'status' => LeadStatus::Completed,
            'visitor_id' => fake()->uuid(),
            'name' => fake()->name(),
            'phone' => '+7999'.fake()->numerify('#######'),
            'answers' => [],
            'source' => 'direct',
            'completed_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => LeadStatus::Draft, 'completed_at' => null]);
    }

    public function missed(): static
    {
        return $this->state(['status' => LeadStatus::Missed, 'completed_at' => null, 'missed_at' => now()]);
    }
}
