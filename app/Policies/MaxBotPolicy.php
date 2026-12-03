<?php

namespace App\Policies;

use App\Models\MaxBot;
use App\Models\User;

class MaxBotPolicy
{
    public function update(User $user, MaxBot $maxBot): bool
    {
        return $maxBot->user_id === $user->id;
    }

    public function delete(User $user, MaxBot $maxBot): bool
    {
        return $maxBot->user_id === $user->id;
    }
}
