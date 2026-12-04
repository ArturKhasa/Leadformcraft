<?php

namespace App\Models;

use Database\Factories\WorkspaceWebhookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Интеграция пространства: адрес CRM, который админ заводит один раз, а участники выбирают в своих формах.
 */
#[Fillable(['name', 'url'])]
#[Hidden(['secret'])]
class WorkspaceWebhook extends Model
{
    /** @use HasFactory<WorkspaceWebhookFactory> */
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::creating(function (WorkspaceWebhook $webhook): void {
            $webhook->secret ??= Str::random(40);
        });
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return HasMany<Form, $this>
     */
    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }
}
