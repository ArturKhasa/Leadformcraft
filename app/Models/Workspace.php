<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Пространство — компания или команда, в которой пользователи работают вместе.
 */
#[Fillable(['name', 'billing_details'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUuids;

    /** Сколько пространств может создать один пользователь. */
    public const int MAX_OWNED = 10;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_details' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Участники пространства.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user');
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function admins(): HasMany
    {
        return $this->memberships()->where('role', WorkspaceRole::Admin);
    }

    /**
     * Первое пространство владельца: только в нём действует бесплатный тариф.
     */
    public function isFirstOfOwner(): bool
    {
        if ($this->owner_id === null) {
            return true;
        }

        return self::query()->where('owner_id', $this->owner_id)->orderBy('created_at')->orderBy('id')->value('id') === $this->id;
    }

    /**
     * Добавляет участника или меняет его роль.
     */
    public function addMember(User $user, WorkspaceRole $role): Membership
    {
        return $this->memberships()->updateOrCreate(['user_id' => $user->id], ['role' => $role]);
    }

    /**
     * @return HasMany<Form, $this>
     */
    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }

    /**
     * @return HasMany<WorkspaceWebhook, $this>
     */
    public function webhooks(): HasMany
    {
        return $this->hasMany(WorkspaceWebhook::class);
    }

    /**
     * @return HasMany<MaxBot, $this>
     */
    public function maxBots(): HasMany
    {
        return $this->hasMany(MaxBot::class);
    }

    /**
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
