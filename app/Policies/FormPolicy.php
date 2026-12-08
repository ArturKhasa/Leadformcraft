<?php

namespace App\Policies;

use App\Models\Form;
use App\Models\User;

class FormPolicy
{
    public function view(User $user, Form $form): bool
    {
        return $this->manages($user, $form);
    }

    public function update(User $user, Form $form): bool
    {
        return $this->manages($user, $form);
    }

    public function delete(User $user, Form $form): bool
    {
        return $this->manages($user, $form);
    }

    /**
     * Формой распоряжается её автор и админы пространства, в котором она создана.
     * Работать с формой можно только из её пространства: в другом она не видна даже автору.
     */
    private function manages(User $user, Form $form): bool
    {
        return $form->workspace_id === $user->workspace_id
            && ($form->user_id === $user->id || $user->isAdminOf($form->workspace_id));
    }
}
