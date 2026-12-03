<?php

namespace App\Policies;

use App\Models\MaxBot;
use App\Models\User;

/**
 * Боты общие для пространства: пользоваться могут все участники, подключать и настраивать — админы.
 */
class MaxBotPolicy
{
    public function create(User $user): bool
    {
        return $user->isAdminOf($user->workspace_id);
    }

    public function update(User $user, MaxBot $maxBot): bool
    {
        return $user->isAdminOf($maxBot->workspace_id);
    }

    public function delete(User $user, MaxBot $maxBot): bool
    {
        return $user->isAdminOf($maxBot->workspace_id);
    }
}
