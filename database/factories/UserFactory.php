<?php

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Как после онбординга: у пользователя своё пространство, и он в нём админ
            'workspace_id' => Workspace::factory(),
            'role' => WorkspaceRole::Admin,
        ];
    }

    /**
     * Обычный участник пространства.
     */
    public function member(?Workspace $workspace = null): static
    {
        return $this->state(fn (): array => ['role' => WorkspaceRole::Member, ...($workspace ? ['workspace_id' => $workspace->id] : [])]);
    }

    /**
     * Админ уже существующего пространства.
     */
    public function adminOf(Workspace $workspace): static
    {
        return $this->state(['role' => WorkspaceRole::Admin, 'workspace_id' => $workspace->id]);
    }

    /**
     * Только что зарегистрировался и ещё не назвал пространство.
     */
    public function withoutWorkspace(): static
    {
        return $this->state(['workspace_id' => null, 'role' => WorkspaceRole::Member]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
