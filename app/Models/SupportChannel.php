<?php

namespace App\Models;

use Database\Factories\SupportChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Бот поддержки сервиса: сообщения людей он пересылает в чат операторов, а ответы операторов — обратно.
 * Назначается только командой support:connect-bot.
 */
#[Fillable(['webhook_secret', 'operator_chat_id', 'link_code'])]
#[Hidden(['webhook_secret', 'link_code'])]
class SupportChannel extends Model
{
    /** @use HasFactory<SupportChannelFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operator_chat_id' => 'integer',
            'update_offset' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MaxBot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(MaxBot::class, 'max_bot_id');
    }

    /**
     * @return HasMany<SupportChat, $this>
     */
    public function chats(): HasMany
    {
        return $this->hasMany(SupportChat::class);
    }

    /**
     * Каналы, в которые уже можно писать: чат операторов привязан.
     *
     * @param  Builder<SupportChannel>  $query
     */
    #[Scope]
    protected function ready(Builder $query): void
    {
        $query->whereNotNull('operator_chat_id');
    }

    /** Адрес, на который мессенджер присылает сообщения бота. */
    public function webhookUrl(): string
    {
        return route('support.webhook', $this);
    }
}
