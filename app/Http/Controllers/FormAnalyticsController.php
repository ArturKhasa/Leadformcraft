<?php

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Models\Form;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class FormAnalyticsController extends Controller
{
    private const array BREAKDOWNS = [
        'source' => 'Источник',
        'utm_source' => 'UTM Source',
        'utm_medium' => 'UTM Medium',
        'utm_campaign' => 'UTM Campaign',
        'platform' => 'Платформа',
        'os' => 'ОС',
        'browser' => 'Браузер',
        'locale' => 'Язык',
        'timezone' => 'Часовой пояс',
    ];

    public function __invoke(Request $request, Form $form): JsonResponse
    {
        $range = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = CarbonImmutable::parse($range['to'] ?? today())->endOfDay();
        $from = CarbonImmutable::parse($range['from'] ?? $to->subDays(29))->startOfDay();

        if ($from->diffInDays($to) > 366) {
            $from = $to->subDays(366)->startOfDay();
        }

        $views = $this->countByDay($form->views()->getQuery(), $from, $to);
        $completed = $this->countByDay($form->leads()->where('status', LeadStatus::Completed)->getQuery(), $from, $to);
        $missed = $this->countByDay($form->leads()->where('status', LeadStatus::Missed)->getQuery(), $from, $to);

        $days = [];

        foreach (CarbonPeriod::create($from, '1 day', $to) as $day) {
            $key = $day->toDateString();
            $days[] = [
                'date' => $key,
                'views' => (int) ($views[$key] ?? 0),
                'leads' => (int) ($completed[$key] ?? 0),
                'missed' => (int) ($missed[$key] ?? 0),
            ];
        }

        $totalViews = (int) $views->sum();
        $totalLeads = (int) $completed->sum();

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => [
                'views' => $totalViews,
                'leads' => $totalLeads,
                'missed' => (int) $missed->sum(),
                'conversion' => $totalViews > 0 ? round(min($totalLeads / $totalViews, 1) * 100, 1) : 0,
            ],
            'days' => $days,
            'breakdowns' => $this->breakdowns($form, $from, $to),
        ]);
    }

    /**
     * @return Collection<string, int>
     */
    private function countByDay(mixed $query, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $query->toBase()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'day');
    }

    /**
     * @return list<array{type: string, title: string, items: list<array{value: string, count: int}>}>
     */
    private function breakdowns(Form $form, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $breakdowns = [];

        foreach (self::BREAKDOWNS as $column => $title) {
            $items = $form->leads()->toBase()
                ->where('status', LeadStatus::Completed->value)
                ->whereBetween('created_at', [$from, $to])
                ->whereNotNull($column)
                ->selectRaw("{$column} as value, COUNT(*) as total")
                ->groupBy($column)
                ->orderByDesc('total')
                ->orderBy($column)
                ->limit(10)
                ->get()
                ->map(fn (object $row): array => ['value' => (string) $row->value, 'count' => (int) $row->total])
                ->all();

            $breakdowns[] = ['type' => $column, 'title' => $title, 'items' => $items];
        }

        return $breakdowns;
    }
}
