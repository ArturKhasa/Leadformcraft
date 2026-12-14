<?php

namespace App\Models;

use Database\Factories\SupportChatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Диалог бота поддержки с человеком. Аккаунт сервиса известен, если человек пришёл по кнопке из кабинета.
 */
#[Fillable(['chat_id', 'messenger_user_id', 'name', 'username'])]
class SupportChat extends Model
{
    /** @use HasFactory<SupportChatFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'chat_id' => 'integer',
            'messenger_user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SupportChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(SupportChannel::class, 'support_channel_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return HasMany<SupportRelay, $this>
     */
    public function relays(): HasMany
    {
        return $this->hasMany(SupportRelay::class);
    }
}
