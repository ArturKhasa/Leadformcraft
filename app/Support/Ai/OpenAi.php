<?php

namespace App\Support\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Клиент OpenAI: ответ модели по заданной схеме и генерация картинок.
 *
 * @see https://platform.openai.com/docs/api-reference
 */
final class OpenAi
{
    /**
     * Без ключа функции с нейросетью выключены.
     */
    public function isEnabled(): bool
    {
        return filled(config('services.openai.key'));
    }

    /**
     * Ответ модели, который гарантированно соответствует JSON-схеме.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     *
     * @throws ConnectionException|RequestException|RuntimeException
     */
    public function structured(string $instructions, string $input, string $schemaName, array $schema): array
    {
        $response = $this->request(90)->post('chat/completions', [
            'model' => config('services.openai.model'),
            'messages' => [
                ['role' => 'system', 'content' => $instructions],
                ['role' => 'user', 'content' => $input],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => $schemaName, 'strict' => true, 'schema' => $schema],
            ],
        ])->throw();

        $content = $response->json('choices.0.message.content');
        $answer = is_string($content) ? json_decode($content, true) : null;

        if (! is_array($answer)) {
            throw new RuntimeException('OpenAI вернул ответ не по схеме: '.mb_substr((string) $response->body(), 0, 500));
        }

        return $answer;
    }

    /**
     * Сгенерированная картинка в виде байтов файла.
     *
     * @param  string  $size  Например, 1536x1024 или 1024x1024
     *
     * @throws ConnectionException|RequestException|RuntimeException
     */
    public function image(string $prompt, string $size): string
    {
        $response = $this->request(90)->post('images/generations', [
            'model' => config('services.openai.image_model'),
            'prompt' => $prompt,
            'size' => $size,
            'quality' => 'low',
            'output_format' => 'jpeg',
        ])->throw();

        $bytes = base64_decode((string) $response->json('data.0.b64_json'), true);

        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('OpenAI не вернул картинку.');
        }

        return $bytes;
    }

    private function request(int $timeout): PendingRequest
    {
        return Http::baseUrl(config('services.openai.api_url'))
            ->withToken(config('services.openai.key'))
            ->withOptions(array_filter(['proxy' => config('services.openai.proxy')]))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout($timeout);
    }
}
