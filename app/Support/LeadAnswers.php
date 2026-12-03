<?php

namespace App\Support;

use App\Enums\BlockType;
use App\Models\Form;
use App\Models\FormBlock;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Проверяет ответы посетителя по блокам формы и превращает их в снимок заявки.
 */
final class LeadAnswers
{
    /**
     * @var Collection<int, FormBlock>
     */
    private Collection $blocks;

    public function __construct(private readonly Form $form)
    {
        $this->blocks = $form->blocks->filter(fn (FormBlock $block): bool => $block->type->group() !== 'content')->values();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function normalize(array $values): array
    {
        $normalized = [];

        foreach ($this->blocks as $block) {
            $value = $values[$block->id] ?? null;

            if ($block->type === BlockType::ListOptions) {
                $normalized[$block->id] = [
                    'options' => is_array($value['options'] ?? null) ? array_values($value['options']) : [],
                    'freeText' => is_string($value['freeText'] ?? null) ? trim($value['freeText']) : '',
                ];

                continue;
            }

            $value = is_scalar($value) ? trim((string) $value) : $value;
            $normalized[$block->id] = $block->type === BlockType::InputPhone && is_string($value)
                ? self::normalizePhone($value)
                : $value;
        }

        return $normalized;
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return '';
        }

        if (! str_starts_with(trim($phone), '+') && strlen($digits) === 11 && $digits[0] === '8') {
            $digits = '7'.substr($digits, 1);
        }

        return '+'.$digits;
    }

    /**
     * Правила для поля `values`. В черновике проверяется только форма данных.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(bool $strict): array
    {
        $rules = ['values' => ['present', 'array']];

        foreach ($this->blocks as $block) {
            $key = "values.{$block->id}";

            if ($block->type === BlockType::ListOptions) {
                $optionIds = array_column($block->data['options'] ?? [], 'id');
                $isMultiple = (bool) ($block->data['canSelectSeveralOptions'] ?? false);

                $rules[$key] = $strict ? ['required', 'array', $this->answeredRule($block)] : ['nullable', 'array'];
                $rules["{$key}.options"] = ['array', 'max:'.($isMultiple ? max(count($optionIds), 1) : 1)];
                $rules["{$key}.options.*"] = ['string', 'distinct', Rule::in($optionIds)];
                $rules["{$key}.freeText"] = ['nullable', 'string', 'max:1000'];

                continue;
            }

            $isVisible = ($block->data['visibility'] ?? 'visible') === 'visible';
            $isRequired = $strict && $isVisible && ($block->data['required'] ?? false);

            $rules[$key] = [
                $isRequired ? 'required' : 'nullable',
                'string',
                'max:255',
                ...($strict && $isVisible ? $this->formatRules($block->type) : []),
            ];
        }

        if ($strict && $this->form->privacy_enabled) {
            $rules['privacy'] = ['accepted'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = ['privacy.accepted' => 'Подтвердите согласие на обработку персональных данных.'];

        foreach ($this->blocks as $block) {
            $messages["values.{$block->id}.required"] = 'Обязательное поле.';
            $messages["values.{$block->id}.regex"] = 'Неверный формат, пример: +79991234567.';
            $messages["values.{$block->id}.email"] = 'Неверный формат, пример: name@mail.ru.';
            $messages["values.{$block->id}.date_format"] = 'Укажите дату полностью.';
            $messages["values.{$block->id}.before_or_equal"] = 'Дата не может быть в будущем.';
        }

        return $messages;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->blocks
            ->mapWithKeys(fn (FormBlock $block): array => ["values.{$block->id}" => $block->label()])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $values  Нормализованные значения.
     * @return list<array<string, mixed>>
     */
    public function snapshot(array $values): array
    {
        $answers = [];

        foreach ($this->blocks as $block) {
            $value = $values[$block->id] ?? null;
            $answer = ['blockId' => $block->id, 'type' => $block->type->value, 'label' => $block->label()];

            if ($block->type === BlockType::ListOptions) {
                $selected = array_values(array_filter(
                    $block->data['options'] ?? [],
                    fn (array $option): bool => in_array($option['id'], $value['options'] ?? [], true),
                ));
                $freeText = ($block->data['canFreeText'] ?? false) ? (string) ($value['freeText'] ?? '') : '';

                if ($selected === [] && $freeText === '') {
                    continue;
                }

                $answers[] = $answer + [
                    'options' => array_map(fn (array $option): array => ['id' => $option['id'], 'label' => $option['label']], $selected),
                    'freeText' => $freeText,
                ];

                continue;
            }

            if (is_string($value) && $value !== '') {
                $answers[] = $answer + ['value' => $value];
            }
        }

        return $answers;
    }

    /**
     * Контакты заявки по ключам: firstName, lastName, middleName, birthday, phone, email, city.
     *
     * @param  array<int, array<string, mixed>>  $answers
     * @return array<string, string>
     */
    public static function contacts(array $answers): array
    {
        $contacts = [];

        foreach ($answers as $answer) {
            $key = BlockType::tryFrom((string) ($answer['type'] ?? ''))?->contactKey();

            if ($key !== null && isset($answer['value'])) {
                $contacts[$key] = (string) $answer['value'];
            }
        }

        return $contacts;
    }

    /**
     * @return array<int, string>
     */
    private function formatRules(BlockType $type): array
    {
        return match ($type) {
            BlockType::InputPhone => ['regex:/^\+[1-9]\d{6,14}$/'],
            BlockType::InputEmail => ['email'],
            BlockType::InputBirthday => ['date_format:Y-m-d', 'before_or_equal:today'],
            default => [],
        };
    }

    private function answeredRule(FormBlock $block): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($block): void {
            if (! ($block->data['required'] ?? false)) {
                return;
            }

            $hasOption = is_array($value['options'] ?? null) && $value['options'] !== [];
            $hasFreeText = ($block->data['canFreeText'] ?? false) && filled($value['freeText'] ?? null);

            if (! $hasOption && ! $hasFreeText) {
                $fail('Выберите вариант ответа.');
            }
        };
    }
}
