<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\User;

/**
 * Fixed texts of the layouts (D-518; F7-01): admin and manager see and change them (Contenuti,
 * ContentManage); the agent never.
 */
class LayoutTextPolicy
{
    public function viewAny(User $user): bool
    {
        return Ability::ContentManage->allows($user->role);
    }

    public function update(User $user): bool
    {
        return Ability::ContentManage->allows($user->role);
    }
}
