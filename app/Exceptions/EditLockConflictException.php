<?php

declare(strict_types=1);

namespace App\Exceptions;

use Carbon\CarbonInterface;
use Throwable;

/**
 * Thrown when a user attempts to edit a record locked by another session (HTTP 423 Locked).
 */
final class EditLockConflictException extends DomainHttpException
{
    public function __construct(
        string $message = 'This record is currently locked by another editor.',
        ?int $lockedByUserId = null,
        ?string $lockedByName = null,
        ?CarbonInterface $lockedAt = null,
        ?string $redirect = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            message: $message,
            statusCode: 423,
            data: [
                'locked' => true,
                'locked_by_user_id' => $lockedByUserId,
                'locked_by_name' => $lockedByName,
                'locked_at' => $lockedAt?->toIso8601String(),
            ],
            redirect: $redirect,
            previous: $previous,
        );
    }
}
