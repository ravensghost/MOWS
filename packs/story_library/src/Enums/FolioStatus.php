<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Publication lifecycle states for a narrative Folio.
 */
enum FolioStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Published = 'published';
}
