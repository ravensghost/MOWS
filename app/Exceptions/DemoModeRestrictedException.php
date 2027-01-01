<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

/**
 * Thrown when a destructive or restricted action is attempted whilst Demo Mode is active (HTTP 403).
 */
final class DemoModeRestrictedException extends DomainHttpException
{
    public function __construct(
        ?string $message = null,
        ?string $redirect = null,
        ?Throwable $previous = null,
    ) {
        $resolvedMessage = $message ?? __('This action is disabled in Demo Mode.');

        parent::__construct(
            message: $resolvedMessage,
            statusCode: 403,
            data: [
                'demo_mode_restricted' => true,
            ],
            redirect: $redirect,
            previous: $previous,
        );
    }
}
