<?php

namespace App\Http\Requests;

use App\Enums\SocialNetwork;
use App\Models\Form;
use App\Support\LeadAnswers;
use App\Support\Social\LaunchResolver;
use App\Support\UserAgent;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ответы посетителя публичной формы: черновик (мягкая проверка) или отправка (строгая).
 */
class PublicLeadRequest extends FormRequest
{
    private ?LeadAnswers $answers = null;

    public function authorize(): bool
    {
        abort_unless($this->form()->isActive(), 404);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('values'))) {
            $this->merge(['values' => $this->leadAnswers()->normalize($this->input('values'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'visitorId' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', 'not_regex:'.SocialNetwork::reservedVisitorPattern()],
            'meta' => ['nullable', 'array'],
            'meta.pageUrl' => ['nullable', 'string', 'max:2048'],
            'meta.referrer' => ['nullable', 'string', 'max:2048'],
            'meta.source' => ['nullable', 'string', 'max:255'],
            'meta.locale' => ['nullable', 'string', 'max:35'],
            'meta.timezone' => ['nullable', 'string', 'max:64'],
            'meta.utm' => ['nullable', 'array'],
            'meta.utm.source' => ['nullable', 'string', 'max:255'],
            'meta.utm.medium' => ['nullable', 'string', 'max:255'],
            'meta.utm.campaign' => ['nullable', 'string', 'max:255'],
            'meta.utm.content' => ['nullable', 'string', 'max:255'],
            'meta.utm.term' => ['nullable', 'string', 'max:255'],
            ...$this->leadAnswers()->rules(strict: ! $this->isDraft()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->leadAnswers()->messages();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->leadAnswers()->attributes();
    }

    public function isDraft(): bool
    {
        return $this->routeIs('public.forms.draft');
    }

    /**
     * Атрибуты заявки: ответы, контакты и сведения об источнике и устройстве.
     *
     * @return array<string, mixed>
     */
    public function leadAttributes(): array
    {
        $answers = $this->leadAnswers()->snapshot($this->validated('values'));
        $contacts = LeadAnswers::contacts($answers);
        $meta = $this->validated('meta') ?? [];
        $referrer = $meta['referrer'] ?? null;
        $launch = app(LaunchResolver::class)->resolve($this, $this->form());

        return [
            // В мини-приложении посетителя определяет его аккаунт в соцсети, а не браузер
            'visitor_id' => $launch?->visitorId() ?? $this->validated('visitorId'),
            ...($launch?->leadAttributes() ?? [
                'social_network' => null, 'max_bot_id' => null, 'max_user_id' => null, 'max_chat_id' => null, 'max_name' => null, 'max_username' => null,
            ]),
            'answers' => $answers,
            'started' => true,
            'name' => trim(implode(' ', array_filter([
                $contacts['lastName'] ?? null, $contacts['firstName'] ?? null, $contacts['middleName'] ?? null,
            ]))) ?: null,
            'phone' => $contacts['phone'] ?? null,
            'email' => isset($contacts['email']) ? mb_strtolower($contacts['email']) : null,
            'source' => ($meta['source'] ?? null) ?: ($launch?->network->value ?? (parse_url((string) $referrer, PHP_URL_HOST) ?: 'direct')),
            'utm_source' => $meta['utm']['source'] ?? null,
            'utm_medium' => $meta['utm']['medium'] ?? null,
            'utm_campaign' => $meta['utm']['campaign'] ?? null,
            'utm_content' => $meta['utm']['content'] ?? null,
            'utm_term' => $meta['utm']['term'] ?? null,
            'referrer' => $referrer,
            'page_url' => $meta['pageUrl'] ?? null,
            'locale' => $meta['locale'] ?? null,
            'timezone' => $meta['timezone'] ?? null,
            'ip' => $this->ip(),
            'user_agent' => mb_substr((string) $this->userAgent(), 0, 1000) ?: null,
            ...UserAgent::parse($this->userAgent()),
        ];
    }

    private function leadAnswers(): LeadAnswers
    {
        return $this->answers ??= new LeadAnswers($this->form()->loadMissing('blocks'));
    }

    private function form(): Form
    {
        return $this->route('form');
    }
}
