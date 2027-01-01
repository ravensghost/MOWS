<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

/**
 * Thrown for failed SVG sanitisation or SSRF URL validation checks (HTTP 422).
 */
final class UnsafeAssetException extends DomainHttpException
{
    public function __construct(
        string $message = 'The supplied asset or URL failed security validation.',
        ?string $reason = null,
        ?string $redirect = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            message: $message,
            statusCode: 422,
            data: array_filter([
                'reason' => $reason,
            ], static fn (mixed $value): bool => $value !== null),
            redirect: $redirect,
            previous: $previous,
        );
    }
}
