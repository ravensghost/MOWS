<?php

declare(strict_types=1);

namespace App\Policies;

use App\Http\Controllers\Controller;
use App\Models\TableOfContent;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Centralises manage_table_of_contents clearance and protects locked Core
 * recovery navigation links from accidental deletion.
 */
final class TableOfContentPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->canManageTableOfContents($user);
    }

    public function view(User $user, TableOfContent $tableOfContent): bool
    {
        return $this->canManageTableOfContents($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageTableOfContents($user);
    }

    public function update(User $user, TableOfContent $tableOfContent): bool
    {
        return $this->canManageTableOfContents($user);
    }

    public function delete(User $user, TableOfContent $tableOfContent): bool
    {
        if (! $this->canManageTableOfContents($user)) {
            return false;
        }

        $url = strtolower(trim((string) ($tableOfContent->destination_url ?? '')));
        $normalised = $url === '' || $url === '/' ? '/' : '/'.ltrim($url, '/');

        return ! in_array($normalised, Controller::CORE_RECOVERY_BOOK_URLS, true);
    }

    private function canManageTableOfContents(User $user): bool
    {
        return $user->can('manage_table_of_contents') || $user->can('manage_navigation');
    }
}
