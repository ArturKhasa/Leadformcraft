<?php

namespace App\Support;

use App\Enums\ProductEventName;
use App\Jobs\SendMetrikaConversion;
use App\Models\Form;
use App\Models\ProductEvent;
use App\Models\User;

/**
 * Записывает шаги пользователя и сообщает о главных из них Яндекс Метрике как о целях.
 */
final class ProductEvents
{
    /**
     * Цель в Метрику уходит один раз — когда пользователь делает шаг впервые.
     */
    public function record(User $user, ProductEventName $name, ?Form $form = null): ProductEvent
    {
        $isFirst = ! $user->productEvents()->where('name', $name)->exists();

        $event = $user->productEvents()->create([
            'workspace_id' => $form?->workspace_id ?? $user->workspace_id,
            'form_id' => $form?->id,
            'name' => $name,
            'created_at' => now(),
        ]);

        if ($isFirst && $name->metrikaGoal() !== null) {
            SendMetrikaConversion::dispatchFor($user, $name->metrikaGoal());
        }

        return $event;
    }
}
