<?php

namespace App\Http\Requests;

use App\Enums\BlockType;
use App\Models\FormBlock;
use App\Support\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFormBlockRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $ownImage = Rule::exists('images', 'id')->where('user_id', $this->user()->id);

        return ['data' => ['required', 'array']] + match ($this->block()->type) {
            BlockType::ListOptions => [
                'data.name' => ['present', 'nullable', 'string', 'max:255'],
                'data.options' => ['present', 'array', 'max:50'],
                'data.options.*.id' => ['required', 'string', 'max:64', 'distinct'],
                'data.options.*.label' => ['present', 'nullable', 'string', 'max:255'],
                'data.options.*.imageId' => ['nullable', 'uuid', $ownImage],
                'data.canFreeText' => ['required', 'boolean'],
                'data.canSelectSeveralOptions' => ['required', 'boolean'],
                'data.optionsWithImages' => ['required', 'boolean'],
                'data.required' => ['required', 'boolean'],
            ],
            BlockType::Text => [
                'data.doc' => ['required', 'array'],
            ],
            BlockType::Images => [
                'data.images' => ['present', 'array', 'max:10'],
                'data.images.*' => ['required', 'uuid', 'distinct', $ownImage],
            ],
            default => [
                'data.visibility' => ['required', Rule::in(['visible', 'hidden'])],
                'data.required' => ['required', 'boolean'],
            ],
        };
    }

    /**
     * Проверенные данные блока в том виде, в котором они хранятся.
     *
     * @return array<string, mixed>
     */
    public function blockData(): array
    {
        $data = $this->validated('data');

        return match ($this->block()->type) {
            BlockType::Text => ['doc' => RichText::sanitize($this->input('data.doc'))],
            BlockType::ListOptions => [
                ...$data,
                'name' => (string) ($data['name'] ?? ''),
                'options' => array_map(fn (array $option): array => [
                    'id' => $option['id'],
                    'label' => (string) ($option['label'] ?? ''),
                    'imageId' => $option['imageId'] ?? null,
                ], $data['options'] ?? []),
            ],
            BlockType::Images => ['images' => array_values($data['images'] ?? [])],
            default => $data,
        };
    }

    private function block(): FormBlock
    {
        return $this->route('block');
    }
}
