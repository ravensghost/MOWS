<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Module;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Centralises Grid Module sync, visibility, and declarative blueprint
 * management clearance.
 */
final class ModulePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->canManageModules($user);
    }

    public function view(User $user, Module $module): bool
    {
        return $this->canManageModules($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageModules($user);
    }

    public function update(User $user, Module $module): bool
    {
        return $this->canManageModules($user);
    }

    public function sync(User $user): bool
    {
        return $this->canManageModules($user);
    }

    public function delete(User $user, Module $module): bool
    {
        return $this->canManageModules($user);
    }

    private function canManageModules(User $user): bool
    {
        return $user->can('manage_books')
            || $user->can('manage_modules')
            || $user->can('manage_pages');
    }
}
