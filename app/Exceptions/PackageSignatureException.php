<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

/**
 * Thrown for Ed25519 signature, checksum, Zip Slip, or Zip Bomb validation failures (HTTP 422).
 */
final class PackageSignatureException extends DomainHttpException
{
    public function __construct(
        string $message = 'Package signature or archive integrity verification failed.',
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
