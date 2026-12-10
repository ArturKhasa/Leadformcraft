<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'planCode' => $this->plan_code,
            'planName' => config("tariffs.plans.{$this->plan_code}.name", $this->plan_code),
            'periodDays' => $this->period_days,
            'amount' => $this->amount,
            'status' => $this->status->value,
            'createdAt' => $this->created_at,
            'paidAt' => $this->paid_at,
            'confirmationUrl' => $this->status === PaymentStatus::Pending ? $this->confirmation_url : null,
            'invoiceNumber' => $this->invoiceLabel(),
            'invoiceUrl' => $this->invoice_number === null ? null : route('workspace.tariff.payments.invoice', $this->id),
        ];
    }
}
