<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Typed interface for external notification channels plugging into Laravel
 * Notifications via PackBridgeService.
 */
interface NotificationChannelProvider
{
    /**
     * Unique channel slug (for example, 'discord', 'ntfy', 'webhook').
     */
    public function channelKey(): string;

    /**
     * Dispatch a formatted notification payload to this channel.
     *
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(array $payload): bool;
}
