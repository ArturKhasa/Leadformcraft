<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Rules\PublicUrl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * Паузы между повторами в секундах.
     *
     * @var list<int>
     */
    private const array RETRY_DELAYS = [10, 60, 300, 900];

    public function __construct(public WebhookDelivery $delivery) {}

    public function handle(): void
    {
        $delivery = $this->delivery;
        $delivery->attempts++;

        if (! PublicUrl::isSafe($delivery->url)) {
            $delivery->fill(['status_code' => null, 'response_body' => null, 'error' => 'Адрес недоступен для отправки.'])->save();

            return;
        }

        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        try {
            $response = Http::timeout(config('leadforms.webhook.timeout'))
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withHeaders([
                    'User-Agent' => 'LeadFormConstructor-Webhook/1.0',
                    'X-LeadForm-Event' => $delivery->event->value,
                    'X-LeadForm-Delivery' => $delivery->id,
                    'X-LeadForm-Signature' => 'sha256='.hash_hmac('sha256', $body, $delivery->form->webhook_secret),
                ])
                ->withBody($body, 'application/json')
                ->post($delivery->url);
        } catch (ConnectionException $exception) {
            $delivery->fill(['status_code' => null, 'response_body' => null, 'error' => $exception->getMessage()])->save();
            $this->retryLater();

            return;
        }

        $delivery->fill([
            'status_code' => $response->status(),
            'response_body' => mb_substr($response->body(), 0, 2000),
            'error' => $response->successful() ? null : "Сервер ответил кодом {$response->status()}.",
            'delivered_at' => $response->successful() ? now() : null,
        ])->save();

        if (! $response->successful()) {
            $this->retryLater();
        }
    }

    /**
     * Возвращает задачу в очередь с нарастающей паузой, пока не исчерпаны попытки.
     */
    private function retryLater(): void
    {
        $attempt = $this->attempts();

        if ($this->job !== null && $attempt < $this->tries) {
            $this->release(self::RETRY_DELAYS[$attempt - 1] ?? 900);
        }
    }
}
