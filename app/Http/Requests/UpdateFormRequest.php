<?php

namespace App\Http\Requests;

use App\Enums\FormStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateFormRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $ownImage = Rule::exists('images', 'id')->where('user_id', $this->user()->id);

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::enum(FormStatus::class)],
            'companyTitle' => ['sometimes', 'nullable', 'string', 'max:100'],
            'title' => ['sometimes', 'nullable', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'descriptionBelowForm' => ['sometimes', 'required', 'boolean'],
            'avatarImageId' => ['sometimes', 'nullable', 'uuid', $ownImage],
            'coverEnabled' => ['sometimes', 'required', 'boolean'],
            'coverImageId' => ['sometimes', 'nullable', 'uuid', $ownImage],
            'theme' => ['sometimes', 'required', Rule::in(array_keys(config('leadforms.themes')))],
            'buttonText' => ['sometimes', 'required', 'string', 'max:40'],
            'successTitle' => ['sometimes', 'required', 'string', 'max:150'],
            'successMessage' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'successUrl' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'submitOnce' => ['sometimes', 'required', 'boolean'],
            'privacyEnabled' => ['sometimes', 'required', 'boolean'],
            'privacyUrl' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'notifyOnLead' => ['sometimes', 'required', 'boolean'],
            // Номера счётчиков попадают в код страницы формы, поэтому только целые числа
            'yandexMetrikaId' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999999999999'],
            'vkPixelId' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999999999999'],
            'avitoPixelId' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999999999999'],
        ];
    }

    /**
     * Проверенные поля с именами столбцов модели.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        return collect($this->validated())
            ->mapWithKeys(fn (mixed $value, string $key): array => [Str::snake($key) => $value])
            ->all();
    }
}
