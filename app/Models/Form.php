<?php

namespace App\Models;

use App\Enums\FormStatus;
use App\Enums\LeadStatus;
use Database\Factories\FormFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'name', 'status', 'company_title', 'title', 'description', 'avatar_image_id', 'cover_enabled', 'cover_image_id',
    'theme', 'button_text', 'success_title', 'success_message', 'success_url', 'submit_once', 'privacy_enabled',
    'privacy_url', 'webhook_url', 'webhook_on_completed', 'webhook_on_missed', 'yandex_metrika_id', 'vk_pixel_id',
])]
#[Hidden(['webhook_secret'])]
class Form extends Model
{
    /** @use HasFactory<FormFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => FormStatus::Active->value,
        'theme' => 'default',
        'button_text' => 'Отправить',
        'success_title' => 'Спасибо за ответы!',
        'success_message' => 'Заявка отправлена',
        'cover_enabled' => true,
        'submit_once' => false,
        'privacy_enabled' => true,
        'webhook_on_completed' => true,
        'webhook_on_missed' => true,
    ];

    protected static function booted(): void
    {
        static::creating(function (Form $form): void {
            $form->webhook_secret ??= Str::random(40);
            // Форма остаётся в пространстве, где её создали.
            $form->workspace_id ??= $form->user?->workspace_id;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FormStatus::class,
            'cover_enabled' => 'boolean',
            'submit_once' => 'boolean',
            'privacy_enabled' => 'boolean',
            'yandex_metrika_id' => 'integer',
            'vk_pixel_id' => 'integer',
            'webhook_on_completed' => 'boolean',
            'webhook_on_missed' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<FormBlock, $this>
     */
    public function blocks(): HasMany
    {
        return $this->hasMany(FormBlock::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function completedLeads(): HasMany
    {
        return $this->leads()->where('status', LeadStatus::Completed);
    }

    /**
     * @return HasMany<FormView, $this>
     */
    public function views(): HasMany
    {
        return $this->hasMany(FormView::class);
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function isActive(): bool
    {
        return $this->status === FormStatus::Active;
    }
}
