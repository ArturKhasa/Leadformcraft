<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Запрос пространства на оплату тарифа и его судьба: ожидает, оплачен, отменён.
 */
#[Fillable(['user_id', 'plan_code', 'period_days', 'amount', 'status', 'paid_at', 'invoice_number', 'buyer'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'period_days' => 'integer',
            'amount' => 'integer',
            'paid_at' => 'datetime',
            'invoice_number' => 'integer',
            'buyer' => 'array',
        ];
    }

    /**
     * Номер счёта, как он печатается: «ЛФ-12». Null — запрос оплачивается не по счёту.
     */
    public function invoiceLabel(): ?string
    {
        return $this->invoice_number === null ? null : config('tariffs.invoice.number_prefix').$this->invoice_number;
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
