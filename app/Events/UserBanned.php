<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched when a member account is banned or suspended so installed packages
 * (such as Track 3 demo_sandbox) can hook cleanup with zero Core edits.
 */
class UserBanned
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly ?User $actor = null,
        public readonly ?string $reason = null
    ) {}
}
