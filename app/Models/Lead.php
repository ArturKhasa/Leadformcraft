<?php

namespace App\Models;

use App\Enums\LeadStatus;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'status', 'visitor_id', 'name', 'phone', 'email', 'answers', 'source', 'utm_source', 'utm_medium', 'utm_campaign',
    'utm_content', 'utm_term', 'referrer', 'page_url', 'ip', 'user_agent', 'platform', 'os', 'browser', 'locale',
    'timezone', 'completed_at', 'missed_at', 'max_bot_id', 'max_user_id', 'max_chat_id', 'max_name', 'max_username', 'started',
])]
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'answers' => '[]',
        'started' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'answers' => 'array',
            'started' => 'boolean',
            'max_user_id' => 'integer',
            'max_chat_id' => 'integer',
            'completed_at' => 'datetime',
            'missed_at' => 'datetime',
            'locked_at' => 'datetime',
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
     * Заявка пришла сверх лимита тарифа: контакты скрыты и в CRM она не ушла.
     */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
