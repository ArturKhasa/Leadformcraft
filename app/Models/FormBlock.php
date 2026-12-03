<?php

namespace App\Models;

use App\Enums\BlockType;
use Database\Factories\FormBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'position', 'data'])]
class FormBlock extends Model
{
    /** @use HasFactory<FormBlockFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BlockType::class,
            'data' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * Подпись поля, которую видит посетитель и получает CRM.
     */
    public function label(): string
    {
        if ($this->type === BlockType::ListOptions) {
            return (string) ($this->data['name'] ?? '') ?: $this->type->label();
        }

        return $this->type->label();
    }
}
