<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TableOfContentParameter;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Centralises manage_table_of_contents clearance and protects locked system
 * display_location and access_clearance parameters from deletion.
 */
final class TableOfContentParameterPolicy
{
    use HandlesAuthorization;

    /**
     * System parameter modes that must never be deleted via the Admin UI.
     *
     * @var list<string>
     */
    private const LOCKED_PARAMETER_MODES = [
        'display_location',
        'access_clearance',
    ];

    public function viewAny(User $user): bool
    {
        return $this->canManageTableOfContents($user);
    }

    public function view(User $user, TableOfContentParameter $parameter): bool
    {
        return $this->canManageTableOfContents($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageTableOfContents($user);
    }

    public function update(User $user, TableOfContentParameter $parameter): bool
    {
        return $this->canManageTableOfContents($user);
    }

    public function delete(User $user, TableOfContentParameter $parameter): bool
    {
        if (! $this->canManageTableOfContents($user)) {
            return false;
        }

        $mode = strtolower(trim((string) ($parameter->parameter_mode ?? '')));

        return ! in_array($mode, self::LOCKED_PARAMETER_MODES, true);
    }

    private function canManageTableOfContents(User $user): bool
    {
        return $user->can('manage_table_of_contents') || $user->can('manage_navigation');
    }
}
