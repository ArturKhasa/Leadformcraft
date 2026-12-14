<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Сообщение бота в чате операторов: ответ на него уходит в диалог, из которого оно пришло.
 */
#[Fillable(['operator_message_id'])]
class SupportRelay extends Model
{
    /**
     * @return BelongsTo<SupportChat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(SupportChat::class, 'support_chat_id');
    }
}
