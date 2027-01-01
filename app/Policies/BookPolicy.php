<?php

declare(strict_types=1);

namespace App\Policies;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Centralises manage_books clearance, locked Core recovery Book protection,
 * and clone / layout-editing permissions for Filament 5 and Core controllers.
 */
final class BookPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->canManageBooks($user);
    }

    public function view(User $user, Book $book): bool
    {
        return $this->canManageBooks($user);
    }

    public function create(User $user): bool
    {
        return $this->canManageBooks($user);
    }

    public function update(User $user, Book $book): bool
    {
        return $this->canManageBooks($user);
    }

    public function editLayout(User $user, Book $book): bool
    {
        return $this->canManageBooks($user);
    }

    public function clone(User $user, Book $book): bool
    {
        return $this->canManageBooks($user);
    }

    public function delete(User $user, Book $book): bool
    {
        if (! $this->canManageBooks($user)) {
            return false;
        }

        return ! $this->isLockedCoreRecoveryBook($book);
    }

    private function canManageBooks(User $user): bool
    {
        return $user->can('manage_books') || $user->can('manage_pages');
    }

    private function isLockedCoreRecoveryBook(Book $book): bool
    {
        $url = strtolower(trim((string) ($book->book_url ?? '')));
        $normalised = $url === '' || $url === '/' ? '/' : '/'.ltrim($url, '/');

        return in_array($normalised, Controller::CORE_RECOVERY_BOOK_URLS, true);
    }
}
