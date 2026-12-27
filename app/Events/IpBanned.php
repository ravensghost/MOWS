<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched when an IP address is added to the site ban list so installed
 * packages can attach cleanup listeners with zero Core edits.
 */
class IpBanned
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly string $ipAddress,
        public readonly ?User $actor = null,
        public readonly ?string $reason = null
    ) {}
}
