<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Handles User lifecycle hooks outside User.php, including syncing legacy
 * `$user->role` assignments to Spatie Roles cleanly on save.
 */
final class UserObserver
{
    public function saved(User $user): void
    {
        $roleName = $user->consumePendingSpatieRole();

        if ($roleName === null || $roleName === '') {
            return;
        }

        $existingRole = Role::where('name', $roleName)
            ->where('guard_name', 'web')
            ->first();

        if ($existingRole) {
            $user->syncRoles([$existingRole]);
        }
    }
}
