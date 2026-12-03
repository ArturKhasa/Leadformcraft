<?php

namespace App\Support;

use App\Enums\LeadStatus;
use App\Models\Form;
use App\Models\FormBlock;
use Illuminate\Support\Collection;

/**
 * Насколько далеко посетитель продвинулся по форме: на каком поле остановился и воронка по полям.
 *
 * Считается по текущему составу формы: скрытые поля и блоки с текстом и картинками посетитель не заполняет.
 */
final class LeadProgress
{
    /**
     * @var Collection<int, FormBlock>
     */
    private Collection $fields;

    public function __construct(Form $form)
    {
        $this->fields = $form->blocks
            ->filter(fn (FormBlock $block): bool => $block->type->group() !== 'content' && ($block->data['visibility'] ?? 'visible') === 'visible')
            ->values();
    }

    /**
     * Поле, на котором посетитель остановился: первое незаполненное после последнего заполненного.
     * null — после последнего ответа незаполненных полей нет (осталось только нажать кнопку).
     *
     * @param  array<int, array<string, mixed>>  $answers
     * @return array{blockId: string, label: string}|null
     */
    public function stoppedAt(array $answers): ?array
    {
        $answered = array_flip(array_column($answers, 'blockId'));
        $next = null;

        foreach ($this->fields as $field) {
            if (isset($answered[$field->id])) {
                $next = null;
            } else {
                $next ??= $field;
            }
        }

        return $next === null ? null : ['blockId' => $next->id, 'label' => $next->label()];
    }

    /**
     * Воронка по полям: сколько начавших заполнили поле и сколько на нём остановились.
     *
     * @param  iterable<object{status: string, answers: string|array<int, array<string, mixed>>}>  $leads  Заявки с хотя бы одним ответом.
     * @return array{steps: list<array{blockId: string, label: string, filled: int, stopped: int}>, stoppedBeforeSubmit: int}
     */
    public function funnel(iterable $leads): array
    {
        $filled = $stopped = array_fill_keys($this->fields->modelKeys(), 0);
        $stoppedBeforeSubmit = 0;

        foreach ($leads as $lead) {
            $answers = is_string($lead->answers) ? (json_decode($lead->answers, true) ?: []) : $lead->answers;

            foreach (array_column($answers, 'blockId') as $blockId) {
                if (isset($filled[$blockId])) {
                    $filled[$blockId]++;
                }
            }

            if ($lead->status === LeadStatus::Completed->value) {
                continue;
            }

            $field = $this->stoppedAt($answers);
            $field === null ? $stoppedBeforeSubmit++ : $stopped[$field['blockId']]++;
        }

        return [
            'steps' => $this->fields->map(fn (FormBlock $field): array => [
                'blockId' => $field->id,
                'label' => $field->label(),
                'filled' => $filled[$field->id],
                'stopped' => $stopped[$field->id],
            ])->all(),
            'stoppedBeforeSubmit' => $stoppedBeforeSubmit,
        ];
    }
}
