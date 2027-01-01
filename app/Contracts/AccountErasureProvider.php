<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Typed interface for GDPR account erasure hooks across Track 2 packages.
 */
interface AccountErasureProvider
{
    /**
     * Scrub or detach package-owned records for a user account being erased.
     */
    public function eraseUserData(int $userId): void;
}
