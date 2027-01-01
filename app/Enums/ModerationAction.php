<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Supported staff moderation outcomes for reported content and accounts.
 */
enum ModerationAction: string
{
    case MarkReviewing = 'mark_reviewing';
    case Dismiss = 'dismiss';
    case Quarantine = 'quarantine';
    case DeleteContent = 'delete_content';
    case LockPersona = 'lock_persona';
    case MuteUser = 'mute_user';
    case SuspendUser = 'suspend_user';
}
