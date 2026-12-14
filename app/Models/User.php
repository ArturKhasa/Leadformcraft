<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\WorkspaceRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'utm_source', 'utm_medium', 'utm_campaign', 'ym_client_id', 'yclid'])]
// workspace_id (пространство, в котором пользователь работает сейчас) меняется только явным кодом, не массовым заполнением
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
            'first_lead_reminded_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Пространство, в котором пользователь работает сейчас.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Все пространства пользователя с ролью в каждом.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Роль в указанном пространстве; null — пользователь в нём не состоит.
     */
    public function roleIn(?string $workspaceId): ?WorkspaceRole
    {
        return $workspaceId === null ? null : $this->memberships->firstWhere('workspace_id', $workspaceId)?->role;
    }

    /**
     * Роль в текущем пространстве.
     *
     * @return Attribute<WorkspaceRole|null, never>
     */
    protected function role(): Attribute
    {
        return Attribute::get(fn (): ?WorkspaceRole => $this->roleIn($this->workspace_id))->withoutObjectCaching();
    }

    /**
     * Админ ли пользователь в указанном пространстве. Права действуют только там, где он работает сейчас.
     */
    public function isAdminOf(?string $workspaceId): bool
    {
        return $workspaceId !== null && $this->workspace_id === $workspaceId && $this->roleIn($workspaceId) === WorkspaceRole::Admin;
    }

    public function isAdmin(): bool
    {
        return $this->isAdminOf($this->workspace_id);
    }

    /**
     * Пространства, которые пользователь создал сам.
     *
     * @return HasMany<Workspace, $this>
     */
    public function ownedWorkspaces(): HasMany
    {
        return $this->hasMany(Workspace::class, 'owner_id');
    }

    /**
     * @return HasMany<ProductEvent, $this>
     */
    public function productEvents(): HasMany
    {
        return $this->hasMany(ProductEvent::class);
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
