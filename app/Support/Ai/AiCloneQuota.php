<?php

namespace App\Support\Ai;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Суточный лимит клонирований с ИИ на одного пользователя. Сутки считаются по московскому времени.
 */
final class AiCloneQuota
{
    private const string TIMEZONE = 'Europe/Moscow';

    public function limit(): int
    {
        return (int) config('leadforms.ai_clone.daily_limit');
    }

    public function used(User $user): int
    {
        return min($this->limit(), (int) Cache::get($this->key($user), 0));
    }

    public function remaining(User $user): int
    {
        return $this->limit() - $this->used($user);
    }

    /**
     * Занимает одну попытку. False — на сегодня попытки закончились.
     */
    public function reserve(User $user): bool
    {
        $key = $this->key($user);

        Cache::add($key, 0, Carbon::now(self::TIMEZONE)->endOfDay());

        if (Cache::increment($key) > $this->limit()) {
            Cache::decrement($key);

            return false;
        }

        return true;
    }

    /**
     * Возвращает попытку, если клонирование не состоялось.
     */
    public function release(User $user): void
    {
        if ((int) Cache::get($this->key($user), 0) > 0) {
            Cache::decrement($this->key($user));
        }
    }

    private function key(User $user): string
    {
        return "ai-clone:{$user->id}:".Carbon::now(self::TIMEZONE)->toDateString();
    }
}
