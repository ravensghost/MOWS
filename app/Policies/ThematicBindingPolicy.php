<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ThematicBinding;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Centralises manage_thematic_bindings clearance, active global default skin
 * deletion protection, and Demo Mode mutation locks.
 */
final class ThematicBindingPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->canManageThematicBindings($user);
    }

    public function view(User $user, ThematicBinding $thematicBinding): bool
    {
        return $this->canManageThematicBindings($user);
    }

    public function create(User $user): bool
    {
        return ! $this->isDemoMode() && $this->canManageThematicBindings($user);
    }

    public function update(User $user, ThematicBinding $thematicBinding): bool
    {
        return ! $this->isDemoMode() && $this->canManageThematicBindings($user);
    }

    public function delete(User $user, ThematicBinding $thematicBinding): bool
    {
        if ($this->isDemoMode() || ! $this->canManageThematicBindings($user)) {
            return false;
        }

        return ! (bool) $thematicBinding->is_global_default;
    }

    private function canManageThematicBindings(User $user): bool
    {
        return $user->can('manage_thematic_bindings') || $user->can('manage_themes');
    }

    private function isDemoMode(): bool
    {
        return filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN);
    }
}
