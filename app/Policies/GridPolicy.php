<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Grid;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Centralises manage_books / manage_grids clearance and prevents deletion
 * of Grids that are currently assigned to one or more Books.
 */
final class GridPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->canManageGrids($user);
    }

    public function view(User $user, Grid $grid): bool
    {
        return $this->canManageGrids($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageGrids($user);
    }

    public function update(User $user, Grid $grid): bool
    {
        return $this->canManageGrids($user);
    }

    public function delete(User $user, Grid $grid): bool
    {
        if (! $this->canManageGrids($user)) {
            return false;
        }

        return ! $grid->books()->exists();
    }

    private function canManageGrids(User $user): bool
    {
        return $user->can('manage_books')
            || $user->can('manage_grids')
            || $user->can('manage_pages');
    }
}
