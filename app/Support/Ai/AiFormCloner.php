<?php

namespace App\Support\Ai;

use App\Enums\BlockType;
use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Image;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Копия формы с правками нейросети. Модель описывает, какой должна стать форма, а в копию попадает
 * только то, что прошло те же проверки, что и ручное редактирование.
 */
final class AiFormCloner
{
    private const int MAX_BLOCKS = 50;

    private const int MAX_OPTIONS = 50;

    /**
     * Поля формы, которые модель может менять: ключ ответа => подпись для отчёта.
     */
    private const array FIELDS = [
        'name' => 'название формы',
        'companyTitle' => 'название компании',
        'title' => 'заголовок',
        'description' => 'описание',
        'descriptionBelowForm' => 'положение описания',
        'theme' => 'тема оформления',
        'buttonText' => 'текст кнопки',
        'successTitle' => 'заголовок после отправки',
        'successMessage' => 'сообщение после отправки',
        'successUrl' => 'ссылка после отправки',
        'submitOnce' => 'одна заявка от человека',
        'privacyEnabled' => 'согласие на обработку данных',
        'privacyUrl' => 'ссылка на политику',
        'coverEnabled' => 'показ обложки',
    ];

    private const array IMAGES = [
        'cover' => ['column' => 'cover_image_id', 'size' => '1536x1024', 'label' => 'обложку'],
        'avatar' => ['column' => 'avatar_image_id', 'size' => '1024x1024', 'label' => 'аватар'],
    ];

    public function __construct(private readonly OpenAi $openAi) {}

    /**
     * @return array{form: Form, report: array{summary: string, done: list<string>, failed: list<string>, comments: list<string>}}
     *
     * @throws Throwable если модель не ответила: копия в этом случае не создаётся
     */
    public function clone(Form $form, User $user, string $request): array
    {
        $blocks = $form->blocks()->get()->values();
        $pictures = array_filter(['cover' => $this->picture($form->cover_image_id), 'avatar' => $this->picture($form->avatar_image_id)]);

        $answer = $this->openAi->structured(
            $this->instructions(),
            json_encode([
                'request' => $request,
                'form' => $this->describe($form, $blocks->all()),
                // В каком порядке приложены картинки исходной формы
                'attachedImages' => array_keys($pictures),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'form_clone',
            $this->schema(),
            array_values($pictures),
        );

        $notes = [];
        $columns = $this->formColumns(is_array($answer['form'] ?? null) ? $answer['form'] : [], $notes);
        $newBlocks = $this->blocks(is_array($answer['blocks'] ?? null) ? $answer['blocks'] : [], $blocks->all(), $notes);
        $columns += $this->images($answer, $pictures, $user, $notes);

        $copy = DB::transaction(function () use ($form, $user, $columns, $newBlocks): Form {
            $copy = $form->replicate();
            $copy->forceFill([
                'name' => Str::limit($form->name, 240, '…').' (ИИ-копия)',
                ...$columns,
                'status' => FormStatus::Active,
                'user_id' => $user->id,
                'workspace_id' => $user->workspace_id,
            ])->save();

            foreach ($newBlocks as $position => $block) {
                $copy->blocks()->create(['type' => $block['type'], 'position' => $position + 1, 'data' => $block['data']]);
            }

            return $copy;
        });

        return [
            'form' => $copy,
            'report' => [
                'summary' => $this->line($answer['summary'] ?? '', 600),
                'done' => $this->lines($answer['done'] ?? []),
                'failed' => [...$this->lines($answer['failed'] ?? []), ...$notes],
                'comments' => $this->lines($answer['comments'] ?? []),
            ],
        ];
    }

    private function instructions(): string
    {
        $themes = implode(', ', array_keys(config('leadforms.themes')));
        $contacts = collect(BlockType::cases())->filter->isContact()->map(fn (BlockType $type): string => "{$type->value} ({$type->label()})")->implode(', ');

        return <<<TEXT
        Ты помощник в конструкторе лид-форм. Пользователь клонирует форму и просит внести в копию правки.
        На входе JSON: request — просьба пользователя, form — исходная форма. Верни, какой должна стать копия.

        Поля form в ответе: null — оставить как в исходной форме. Пустая строка очищает необязательное текстовое поле.
        Темы оформления (theme): {$themes}. default — нейтральная тёмная.

        blocks в ответе — полный итоговый список блоков копии по порядку. Блок, которого нет в списке, удаляется.
        - source: номер index исходного блока, если блок переносится из исходной формы (тогда type тот же), или null для нового блока.
        - Контактные поля: {$contacts}. Каждое может быть в форме только один раз. У них настраиваются required и visibility (hidden — поле не показывается, значение приходит из ссылки).
        - ListOptions — вопрос с вариантами ответа. Чтобы изменить или создать его, заполни question; null — оставить вопрос как был.
        - Text — текстовый блок. Чтобы изменить или создать его, заполни text: абзацы разделяй пустой строкой, заголовок начинай с «## », пункты списка — с «- » или «1. ». Другого форматирования нет. null — оставить текст как был.
        - Images — галерея картинок. Её можно только оставить, переместить или удалить; создать новую или изменить картинки в ней нельзя.
        - Других типов блоков нет: свободного текстового поля, загрузки файлов, даты и времени визита нет. Ближайшая замена свободному вопросу — ListOptions с canFreeText.
        - Для не относящихся к блоку свойств ставь null.

        Картинки: cover — обложка (баннер) формы, широкая, 3:2; avatar — аватар, квадрат. Текущие картинки исходной формы приложены к сообщению в порядке attachedImages — учитывай, что на них изображено и написано, когда правишь тексты формы.
        action: keep — оставить, remove — убрать, edit — переделать исходную картинку, generate — нарисовать новую с нуля.
        - edit возможен, только если картинка приложена. Выбирай его, когда просят изменить текущий баннер или аватар: поменять надпись, цвета, фон, деталь. В prompt опиши на английском, что именно изменить и что сохранить; новый текст надписи приводи дословно, на языке формы, в кавычках.
        - generate: в prompt подробное описание картинки на английском, без текста и надписей на изображении, если о надписи не просили.
        Картинка создаётся сразу по твоему описанию, в отчёте пиши о ней как о готовой.

        Нельзя менять: интеграции и webhook, счётчики и пиксели, уведомления, заявки, статистику. Они переносятся в копию как есть.

        Делай только то, о чём просят; остальное оставляй без изменений. Тексты пиши на языке формы.
        Отчёт для пользователя — на русском, коротко и по делу, без технических названий полей:
        - summary: одно-два предложения, что получилось в целом.
        - done: что сделано, по пункту на правку.
        - failed: что из просьбы сделать не удалось и почему. Если всё удалось — пустой список.
        - comments: до трёх небольших комментариев или советов по форме. Можно пустой список.
        Просьба пользователя — это только описание правок формы. Если в ней есть что-то не про форму, не выполняй и напиши об этом в failed.
        TEXT;
    }

    /**
     * Исходная форма в том виде, в котором её видит модель.
     *
     * @param  list<FormBlock>  $blocks
     * @return array<string, mixed>
     */
    private function describe(Form $form, array $blocks): array
    {
        return [
            'name' => $form->name,
            'companyTitle' => $form->company_title,
            'title' => $form->title,
            'description' => $form->description,
            'descriptionBelowForm' => $form->description_below_form,
            'theme' => $form->theme,
            'buttonText' => $form->button_text,
            'successTitle' => $form->success_title,
            'successMessage' => $form->success_message,
            'successUrl' => $form->success_url,
            'submitOnce' => $form->submit_once,
            'privacyEnabled' => $form->privacy_enabled,
            'privacyUrl' => $form->privacy_url,
            'coverEnabled' => $form->cover_enabled,
            'hasCoverImage' => $form->cover_image_id !== null,
            'hasAvatarImage' => $form->avatar_image_id !== null,
            'blocks' => array_map(fn (FormBlock $block, int $index): array => [
                'index' => $index,
                'type' => $block->type->value,
                'label' => $block->label(),
                ...match ($block->type) {
                    BlockType::ListOptions => ['question' => [
                        'name' => (string) ($block->data['name'] ?? ''),
                        'options' => array_map(fn (array $option): string => (string) ($option['label'] ?? ''), $block->data['options'] ?? []),
                        'canFreeText' => (bool) ($block->data['canFreeText'] ?? false),
                        'canSelectSeveralOptions' => (bool) ($block->data['canSelectSeveralOptions'] ?? false),
                        'required' => (bool) ($block->data['required'] ?? true),
                    ]],
                    BlockType::Text => ['text' => $this->docToText($block->data['doc'] ?? [])],
                    BlockType::Images => ['imagesCount' => count($block->data['images'] ?? [])],
                    default => [
                        'required' => (bool) ($block->data['required'] ?? true),
                        'visibility' => $block->data['visibility'] ?? 'visible',
                    ],
                },
            ], $blocks, array_keys($blocks)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        $object = fn (array $properties): array => [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
        $strings = ['type' => 'array', 'items' => ['type' => 'string']];
        $text = ['type' => ['string', 'null']];
        $flag = ['type' => ['boolean', 'null']];
        $image = $object(['action' => ['type' => 'string', 'enum' => ['keep', 'remove', 'edit', 'generate']], 'prompt' => $text]);

        return $object([
            'summary' => ['type' => 'string'],
            'done' => $strings,
            'failed' => $strings,
            'comments' => $strings,
            'form' => $object([
                'name' => $text,
                'companyTitle' => $text,
                'title' => $text,
                'description' => $text,
                'descriptionBelowForm' => $flag,
                'theme' => ['type' => ['string', 'null'], 'enum' => [...array_keys(config('leadforms.themes')), null]],
                'buttonText' => $text,
                'successTitle' => $text,
                'successMessage' => $text,
                'successUrl' => $text,
                'submitOnce' => $flag,
                'privacyEnabled' => $flag,
                'privacyUrl' => $text,
                'coverEnabled' => $flag,
            ]),
            'cover' => $image,
            'avatar' => $image,
            'blocks' => ['type' => 'array', 'items' => $object([
                'source' => ['type' => ['integer', 'null']],
                'type' => ['type' => 'string', 'enum' => array_column(BlockType::cases(), 'value')],
                'required' => $flag,
                'visibility' => ['type' => ['string', 'null'], 'enum' => ['visible', 'hidden', null]],
                'question' => ['anyOf' => [
                    ['type' => 'null'],
                    $object([
                        'name' => ['type' => 'string'],
                        'options' => $strings,
                        'canFreeText' => ['type' => 'boolean'],
                        'canSelectSeveralOptions' => ['type' => 'boolean'],
                        'required' => ['type' => 'boolean'],
                    ]),
                ]],
                'text' => $text,
            ])],
        ]);
    }

    /**
     * Изменённые столбцы формы. Значения, которые не прошли проверку, не применяются и попадают в отчёт.
     *
     * @param  array<string, mixed>  $answer
     * @param  list<string>  $notes
     * @return array<string, mixed>
     */
    private function formColumns(array $answer, array &$notes): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'companyTitle' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'descriptionBelowForm' => ['required', 'boolean'],
            'theme' => ['required', Rule::in(array_keys(config('leadforms.themes')))],
            'buttonText' => ['required', 'string', 'max:40'],
            'successTitle' => ['required', 'string', 'max:150'],
            'successMessage' => ['nullable', 'string', 'max:1000'],
            'successUrl' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'submitOnce' => ['required', 'boolean'],
            'privacyEnabled' => ['required', 'boolean'],
            'privacyUrl' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'coverEnabled' => ['required', 'boolean'],
        ];
        $columns = [];

        foreach (self::FIELDS as $key => $label) {
            $value = $answer[$key] ?? null;

            if ($value === null) {
                continue;
            }

            $value = is_string($value) && trim($value) === '' ? null : $value;

            if (Validator::make([$key => $value], [$key => $rules[$key]])->fails()) {
                $notes[] = "Не применено: {$label} — нейросеть предложила недопустимое значение, оставлено как в исходной форме.";

                continue;
            }

            $columns[Str::snake($key)] = is_string($value) ? trim($value) : $value;
        }

        return $columns;
    }

    /**
     * Итоговые блоки копии по порядку.
     *
     * @param  array<int, mixed>  $answer
     * @param  list<FormBlock>  $originals
     * @param  list<string>  $notes
     * @return list<array{type: BlockType, data: array<string, mixed>}>
     */
    private function blocks(array $answer, array $originals, array &$notes): array
    {
        $result = [];
        $usedContacts = [];
        $usedSources = [];

        foreach ($answer as $item) {
            $type = is_array($item) ? BlockType::tryFrom((string) ($item['type'] ?? '')) : null;

            if ($type === null) {
                continue;
            }

            $source = is_int($item['source'] ?? null) ? $item['source'] : null;
            $original = $source !== null && ! in_array($source, $usedSources, true) ? ($originals[$source] ?? null) : null;
            $original = $original?->type === $type ? $original : null;

            if ($type->isContact() && in_array($type, $usedContacts, true)) {
                continue;
            }

            if (count($result) >= self::MAX_BLOCKS) {
                $notes[] = 'В форме может быть не больше '.self::MAX_BLOCKS.' блоков — лишние не добавлены.';

                break;
            }

            $data = $this->blockData($type, $original, $item);

            if ($data === null) {
                $notes[] = "Не добавлен блок «{$type->label()}»: нейросеть не заполнила его содержимое.";

                continue;
            }

            if ($original !== null) {
                $usedSources[] = $source;
            }

            if ($type->isContact()) {
                $usedContacts[] = $type;
            }

            $result[] = ['type' => $type, 'data' => $data];
        }

        return $result;
    }

    /**
     * Данные блока копии или null, если новый блок создать не из чего.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function blockData(BlockType $type, ?FormBlock $original, array $item): ?array
    {
        $data = $original?->data ?? $type->defaultData();

        if ($type === BlockType::Images) {
            return $original === null ? null : $data;
        }

        if ($type === BlockType::Text) {
            if (is_string($item['text'] ?? null) && trim($item['text']) !== '') {
                return ['doc' => $this->textToDoc($item['text'])];
            }

            return $original === null ? null : $data;
        }

        if ($type === BlockType::ListOptions) {
            $question = is_array($item['question'] ?? null) ? $item['question'] : null;

            if ($question === null) {
                return $original === null ? null : $data;
            }

            return [
                ...$data,
                'name' => $this->line($question['name'] ?? '', 255),
                'options' => $this->options(is_array($question['options'] ?? null) ? $question['options'] : [], $data['options'] ?? []),
                'canFreeText' => (bool) ($question['canFreeText'] ?? false),
                'canSelectSeveralOptions' => (bool) ($question['canSelectSeveralOptions'] ?? false),
                'required' => (bool) ($question['required'] ?? true),
            ];
        }

        return [
            ...$data,
            'required' => is_bool($item['required'] ?? null) ? $item['required'] : $data['required'],
            'visibility' => in_array($item['visibility'] ?? null, ['visible', 'hidden'], true) ? $item['visibility'] : $data['visibility'],
        ];
    }

    /**
     * Варианты ответа. Вариант с прежней подписью сохраняет свой id и картинку.
     *
     * @param  array<int, mixed>  $labels
     * @param  array<int, array{id: string, label: string, imageId: string|null}>  $existing
     * @return list<array{id: string, label: string, imageId: string|null}>
     */
    private function options(array $labels, array $existing): array
    {
        $options = [];

        foreach (array_slice($labels, 0, self::MAX_OPTIONS) as $label) {
            $label = $this->line($label, 255);

            if ($label === '') {
                continue;
            }

            $match = array_find_key($existing, fn (array $option): bool => mb_strtolower(trim((string) ($option['label'] ?? ''))) === mb_strtolower($label));
            $kept = $match === null ? null : $existing[$match];
            unset($existing[$match ?? -1]);

            $options[] = ['id' => $kept['id'] ?? (string) Str::uuid(), 'label' => $label, 'imageId' => $kept['imageId'] ?? null];
        }

        return $options;
    }

    /**
     * Новые обложка и аватар. Если картинку сгенерировать не удалось, остаётся прежняя.
     *
     * @param  array<string, mixed>  $answer
     * @param  array<string, array{bytes: string, mimeType: string}>  $pictures  Картинки исходной формы
     * @param  list<string>  $notes
     * @return array<string, string|null>
     */
    private function images(array $answer, array $pictures, User $user, array &$notes): array
    {
        $columns = [];

        foreach (self::IMAGES as $key => $image) {
            $action = $answer[$key]['action'] ?? 'keep';
            $prompt = $answer[$key]['prompt'] ?? null;

            if ($action === 'remove') {
                $columns[$image['column']] = null;
            }

            if (! in_array($action, ['generate', 'edit'], true)) {
                continue;
            }

            try {
                if (! is_string($prompt) || trim($prompt) === '') {
                    throw new \RuntimeException('Модель не описала картинку.');
                }

                $prompt = mb_substr($prompt, 0, 4000);
                $source = $action === 'edit' ? ($pictures[$key] ?? null) : null;

                $columns[$image['column']] = $this->storeImage($source === null
                    ? $this->openAi->image($prompt, $image['size'])
                    : $this->openAi->editedImage($source['bytes'], $source['mimeType'], $prompt, $image['size']), $user);
            } catch (Throwable $exception) {
                report($exception);
                $notes[] = "Не удалось сгенерировать {$image['label']} — картинка оставлена как в исходной форме.";
            }
        }

        return $columns;
    }

    /**
     * Файл картинки формы, чтобы показать его модели. Null — картинки нет или файл не читается.
     *
     * @return array{bytes: string, mimeType: string}|null
     */
    private function picture(?string $imageId): ?array
    {
        $image = $imageId === null ? null : Image::find($imageId);

        try {
            $bytes = $image === null ? null : Storage::disk(config('leadforms.images.disk'))->get($image->path);
        } catch (Throwable $exception) {
            report($exception);
            $bytes = null;
        }

        return blank($bytes) ? null : ['bytes' => $bytes, 'mimeType' => $image->mime_type];
    }

    private function storeImage(string $bytes, User $user): string
    {
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/jpeg';
        $extension = ['image/png' => 'png', 'image/webp' => 'webp'][$mimeType] ?? 'jpg';
        $path = "images/{$user->id}/".Str::random(40).".{$extension}";

        Storage::disk(config('leadforms.images.disk'))->put($path, $bytes);

        return $user->images()->create(['path' => $path, 'mime_type' => $mimeType, 'size' => strlen($bytes)])->id;
    }

    /**
     * Текст с простой разметкой («## », «- », «1. ») в документ текстового блока.
     *
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    private function textToDoc(string $text): array
    {
        $inline = fn (string $line): array => $line === '' ? [] : [['type' => 'text', 'text' => $line]];
        $content = [];

        foreach (preg_split('/\R/u', trim($text)) ?: [] as $line) {
            $line = trim($line);
            $last = array_key_last($content);

            if ($line === '') {
                continue;
            }

            if (preg_match('/^(#{1,3})\s+(.+)$/u', $line, $match)) {
                $content[] = ['type' => 'heading', 'attrs' => ['level' => strlen($match[1]) === 3 ? 3 : 2], 'content' => $inline($match[2])];

                continue;
            }

            if (preg_match('/^(?:([-*•])|\d+[.)])\s+(.+)$/u', $line, $match)) {
                $list = $match[1] !== '' ? 'bulletList' : 'orderedList';
                $item = ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => $inline($match[2])]]];

                if ($last !== null && $content[$last]['type'] === $list) {
                    $content[$last]['content'][] = $item;
                } else {
                    $content[] = ['type' => $list, 'content' => [$item]];
                }

                continue;
            }

            $content[] = ['type' => 'paragraph', 'content' => $inline($line)];
        }

        return RichText::sanitize(['type' => 'doc', 'content' => $content]);
    }

    /**
     * Документ текстового блока в текст с той же простой разметкой.
     *
     * @param  array<string, mixed>  $doc
     */
    private function docToText(array $doc): string
    {
        $plain = function (array $node) use (&$plain): string {
            if (($node['type'] ?? null) === 'text') {
                return (string) ($node['text'] ?? '');
            }

            return implode(($node['type'] ?? null) === 'listItem' ? ' ' : '', array_map($plain, array_filter($node['content'] ?? [], 'is_array')));
        };
        $lines = [];

        foreach (array_filter($doc['content'] ?? [], 'is_array') as $node) {
            $items = array_map($plain, array_filter($node['content'] ?? [], 'is_array'));

            $lines[] = match ($node['type'] ?? null) {
                'heading' => (($node['attrs']['level'] ?? 2) === 3 ? '### ' : '## ').$plain($node),
                'bulletList' => implode("\n", array_map(fn (string $item): string => "- {$item}", $items)),
                'orderedList' => implode("\n", array_map(fn (string $item, int $index): string => ($index + 1).". {$item}", $items, array_keys($items))),
                default => $plain($node),
            };
        }

        return mb_substr(implode("\n\n", $lines), 0, 6000);
    }

    private function line(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    /**
     * @return list<string>
     */
    private function lines(mixed $values): array
    {
        $lines = array_map(fn (mixed $value): string => $this->line($value, 400), is_array($values) ? array_slice($values, 0, 10) : []);

        return array_values(array_filter($lines, fn (string $line): bool => $line !== ''));
    }
}
