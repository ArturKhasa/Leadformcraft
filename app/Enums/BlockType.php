<?php

namespace App\Enums;

enum BlockType: string
{
    case InputFirstName = 'InputFirstName';
    case InputLastName = 'InputLastName';
    case InputMiddleName = 'InputMiddleName';
    case InputBirthday = 'InputBirthday';
    case InputPhone = 'InputPhone';
    case InputEmail = 'InputEmail';
    case InputCity = 'InputCity';
    case ListOptions = 'ListOptions';
    case Text = 'Text';
    case Images = 'Images';

    public function label(): string
    {
        return match ($this) {
            self::InputFirstName => 'Имя',
            self::InputLastName => 'Фамилия',
            self::InputMiddleName => 'Отчество',
            self::InputBirthday => 'День рождения',
            self::InputPhone => 'Номер телефона',
            self::InputEmail => 'Почта',
            self::InputCity => 'Город',
            self::ListOptions => 'Варианты ответов',
            self::Text => 'Текст',
            self::Images => 'Изображения',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::ListOptions => 'questions',
            self::Text, self::Images => 'content',
            default => 'contacts',
        };
    }

    /**
     * Контактное поле может быть добавлено в форму только один раз.
     */
    public function isContact(): bool
    {
        return $this->group() === 'contacts';
    }

    /**
     * Ключ контакта в теле webhook.
     */
    public function contactKey(): ?string
    {
        return match ($this) {
            self::InputFirstName => 'firstName',
            self::InputLastName => 'lastName',
            self::InputMiddleName => 'middleName',
            self::InputBirthday => 'birthday',
            self::InputPhone => 'phone',
            self::InputEmail => 'email',
            self::InputCity => 'city',
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultData(): array
    {
        return match ($this) {
            self::ListOptions => [
                'name' => '',
                'options' => [],
                'canFreeText' => false,
                'canSelectSeveralOptions' => false,
                'optionsWithImages' => false,
                'required' => true,
            ],
            self::Text => ['doc' => ['type' => 'doc', 'content' => []]],
            self::Images => ['images' => []],
            default => ['visibility' => 'visible', 'required' => true],
        };
    }
}
