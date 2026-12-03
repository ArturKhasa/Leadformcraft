<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\WorkspaceRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
// workspace_id и role меняются только явным кодом (онбординг, управление командой), не массовым заполнением
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => WorkspaceRole::class,
        ];
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => WorkspaceRole::Member->value,
    ];

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Админ ли пользователь в указанном пространстве.
     */
    public function isAdminOf(?string $workspaceId): bool
    {
        return $workspaceId !== null && $this->workspace_id === $workspaceId && $this->role === WorkspaceRole::Admin;
    }

    public function isAdmin(): bool
    {
        return $this->isAdminOf($this->workspace_id);
    }

    /**
     * @return HasMany<Form, $this>
     */
    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }

    /**
     * @return HasMany<MaxBot, $this>
     */
    public function maxBots(): HasMany
    {
        return $this->hasMany(MaxBot::class);
    }

    /**
     * @return HasMany<Image, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(Image::class);
    }
}
