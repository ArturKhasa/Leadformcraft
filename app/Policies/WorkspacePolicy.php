<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    /**
     * Создавать участников, менять роли и сбрасывать пароли может только админ пространства.
     */
    public function manageUsers(User $user, Workspace $workspace): bool
    {
        return $user->isAdminOf($workspace->id);
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $user->isAdminOf($workspace->id);
    }
}
