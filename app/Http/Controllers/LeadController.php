<?php

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Http\Resources\LeadResource;
use App\Models\Form;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public const array FILTER_COLUMNS = [
        'source' => 'Источник',
        'utm_source' => 'UTM Source',
        'utm_medium' => 'UTM Medium',
        'utm_campaign' => 'UTM Campaign',
        'utm_content' => 'UTM Content',
        'utm_term' => 'UTM Term',
    ];

    public function index(Request $request, Form $form): AnonymousResourceCollection
    {
        $leads = self::filtered($request, $form)
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate(20);

        // Форма с блоками нужна ресурсу, чтобы показать, на каком поле остановился посетитель.
        $form->loadMissing('blocks');
        $leads->getCollection()->each->setRelation('form', $form);

        return LeadResource::collection($leads);
    }

    public function filters(Form $form): JsonResponse
    {
        $filters = [];

        foreach (self::FILTER_COLUMNS as $column => $title) {
            $filters[] = [
                'type' => $column,
                'title' => $title,
                'items' => $form->leads()
                    ->where('status', '!=', LeadStatus::Draft)
                    ->whereNotNull($column)
                    ->distinct()
                    ->orderBy($column)
                    ->limit(200)
                    ->pluck($column),
            ];
        }

        return response()->json(['filters' => $filters]);
    }

    public function destroy(Form $form, Lead $lead): JsonResponse
    {
        $lead->delete();

        return response()->json(status: 204);
    }

    /**
     * Заявки формы с учётом фильтров запроса; черновики никогда не попадают в выборку.
     *
     * @return HasMany<Lead, Form>
     */
    public static function filtered(Request $request, Form $form): HasMany
    {
        $filters = $request->validate([
            // opened — открыли форму в MAX и ничего не ввели; missed — начали заполнять и не отправили
            'status' => ['nullable', Rule::in(['all', 'opened', LeadStatus::Completed->value, LeadStatus::Missed->value])],
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            ...collect(self::FILTER_COLUMNS)->keys()->flatMap(fn (string $column): array => [
                $column => ['nullable', 'array', 'max:50'],
                "{$column}.*" => ['string', 'max:255'],
            ])->all(),
        ]);

        $status = $filters['status'] ?? 'all';

        $query = $form->leads()
            ->when(
                $status === 'all',
                fn (Builder $query) => $query->where('status', '!=', LeadStatus::Draft),
                fn (Builder $query) => $query
                    ->where('status', $status === 'opened' ? LeadStatus::Missed : $status)
                    ->when($status === 'opened', fn (Builder $query) => $query->where('started', false))
                    ->when($status === LeadStatus::Missed->value, fn (Builder $query) => $query->where('started', true)),
            )
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', $to.' 23:59:59'))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $like = '%'.mb_strtolower(addcslashes($search, '%_\\')).'%';

                // Скрытые тарифом заявки по контактам не ищутся: иначе их можно было бы подобрать перебором
                $query->whereNull('locked_at')->where(function (Builder $query) use ($like): void {
                    $query->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhere('phone', 'like', $like);
                });
            });

        foreach (array_keys(self::FILTER_COLUMNS) as $column) {
            $query->when($filters[$column] ?? null, fn (Builder $query, array $values) => $query->whereIn($column, $values));
        }

        return $query;
    }
}
