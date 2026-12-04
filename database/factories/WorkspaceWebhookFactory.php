<?php

namespace Database\Factories;

use App\Models\Workspace;
use App\Models\WorkspaceWebhook;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkspaceWebhook>
 */
class WorkspaceWebhookFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => 'CRM',
            'url' => 'https://crm.example.com/shared',
        ];
    }
}
