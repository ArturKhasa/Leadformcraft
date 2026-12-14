<?php

namespace App\Models;

use App\Enums\ProductEventName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Шаг пользователя в сервисе: создал форму, скопировал ссылку, открыл тариф.
 */
#[Fillable(['workspace_id', 'form_id', 'name', 'created_at'])]
class ProductEvent extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => ProductEventName::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
