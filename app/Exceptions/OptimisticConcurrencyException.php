<?php

declare(strict_types=1);

namespace App\Exceptions;

use Carbon\CarbonInterface;
use Throwable;

/**
 * Thrown when a submitted update conflicts with a newer saved revision (HTTP 409 Conflict).
 */
final class OptimisticConcurrencyException extends DomainHttpException
{
    public function __construct(
        string $message = 'This record was modified by another session. Please reload and review your changes.',
        ?CarbonInterface $currentUpdatedAt = null,
        ?string $redirect = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            message: $message,
            statusCode: 409,
            data: [
                'conflict' => true,
                'current_updated_at' => $currentUpdatedAt?->toIso8601String(),
            ],
            redirect: $redirect,
            previous: $previous,
        );
    }
}
