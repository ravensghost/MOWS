<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RouteAlias;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Centralises route alias CRUD clearance for Table of Contents, Configurations,
 * and Webmaster administrators.
 */
final class RouteAliasPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->canManageRouteAliases($user);
    }

    public function view(User $user, RouteAlias $routeAlias): bool
    {
        return $this->canManageRouteAliases($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageRouteAliases($user);
    }

    public function update(User $user, RouteAlias $routeAlias): bool
    {
        return $this->canManageRouteAliases($user);
    }

    public function delete(User $user, RouteAlias $routeAlias): bool
    {
        return $this->canManageRouteAliases($user);
    }

    private function canManageRouteAliases(User $user): bool
    {
        return $user->can('manage_table_of_contents')
            || $user->can('manage_configurations')
            || $user->can('manage_settings')
            || $user->role === 'webmaster'
            || $user->hasRole('webmaster');
    }
}
