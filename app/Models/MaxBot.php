<?php

namespace App\Models;

use App\Enums\SocialNetwork;
use Database\Factories\MaxBotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Чат-бот MAX или Telegram: его мини-приложение открывает формы своего пространства, а общий бот сервиса — формы любого.
 * Таблица и колонка max_user_id названы по первому мессенджеру; чей это бот, говорит platform.
 */
#[Fillable(['platform', 'max_user_id', 'username', 'name', 'token', 'default_form_id'])]
#[Hidden(['token'])]
class MaxBot extends Model
{
    /** @use HasFactory<MaxBotFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'platform' => SocialNetwork::Max->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => SocialNetwork::class,
            'max_user_id' => 'integer',
            'token' => 'encrypted',
            'is_shared' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MaxBot $bot): void {
            // Бот общий для пространства того, кто его подключил.
            $bot->workspace_id ??= $bot->user?->workspace_id;
        });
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
     * Боты, в которых можно открывать формы пространства: его собственные и общий бот сервиса.
     *
     * @param  Builder<MaxBot>  $query
     */
    #[Scope]
    protected function availableTo(Builder $query, ?string $workspaceId): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('is_shared', true)
            ->when($workspaceId !== null, fn (Builder $query) => $query->orWhere('workspace_id', $workspaceId)));
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function defaultForm(): BelongsTo
    {
        return $this->belongsTo(Form::class, 'default_form_id');
    }

    /** Ссылка, открывающая форму в мини-приложении бота. */
    public function formLink(Form $form): string
    {
        return "{$this->link()}?startapp={$form->id}";
    }

    /** Адрес бота в его мессенджере. */
    public function link(): string
    {
        return ($this->platform === SocialNetwork::Telegram ? 'https://t.me/' : 'https://max.ru/').$this->username;
    }

    /** Адрес страницы, который владелец вписывает в настройки мини-приложения своего бота. */
    public function miniAppUrl(): string
    {
        return url(($this->platform === SocialNetwork::Telegram ? '/tg/' : '/max/').$this->username);
    }
}
