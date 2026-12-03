<?php

namespace Database\Factories;

use App\Enums\BlockType;
use App\Models\Form;
use App\Models\FormBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormBlock>
 */
class FormBlockFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_id' => Form::factory(),
            'type' => BlockType::InputFirstName,
            'position' => 1,
            'data' => BlockType::InputFirstName->defaultData(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function ofType(BlockType $type, array $data = []): static
    {
        return $this->state(['type' => $type, 'data' => [...$type->defaultData(), ...$data]]);
    }

    /**
     * Вопрос с двумя вариантами ответа: «yes» и «no».
     *
     * @param  array<string, mixed>  $data
     */
    public function question(array $data = []): static
    {
        return $this->ofType(BlockType::ListOptions, [
            'name' => 'Нужна доставка?',
            'options' => [
                ['id' => 'yes', 'label' => 'Да', 'imageId' => null],
                ['id' => 'no', 'label' => 'Нет', 'imageId' => null],
            ],
            ...$data,
        ]);
    }
}
