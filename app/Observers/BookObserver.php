<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Book;
use Illuminate\Support\Facades\Cache;

/**
 * Handles cache invalidation and parent/pivot timestamp synchronisation
 * whenever a Book record is saved or deleted.
 */
final class BookObserver
{
    public function saved(Book $book): void
    {
        $this->flushBookCaches($book);
    }

    public function deleted(Book $book): void
    {
        $this->flushBookCaches($book);
    }

    private function flushBookCaches(Book $book): void
    {
        Cache::forget('books_published_index');

        $url = trim((string) ($book->book_url ?? ''));
        if ($url !== '') {
            $normalised = $url === '/' ? '/' : '/'.ltrim($url, '/');
            Cache::forget('nav_key_'.md5($normalised));
        }
    }
}
