<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Typed domain event dispatched whenever Books, Grids, Modules, Table of Contents,
 * Route Aliases, or Thematic Bindings are created, updated, or deleted.
 */
final class SiteBuilderStructureChanged
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly string $entityType,
        public readonly string $action,
        public readonly int|string|null $entityId = null,
        public readonly ?string $summary = null,
        public readonly ?User $actor = null,
    ) {}
}
