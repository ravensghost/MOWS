<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\SiteBuilderStructureChanged;
use App\Services\AuditLogService;

/**
 * Synchronous listener (QUEUE_CONNECTION=sync) recording AuditLogService entries
 * whenever SiteBuilderStructureChanged is dispatched.
 */
final class RecordSiteBuilderAuditLog
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function handle(SiteBuilderStructureChanged $event): void
    {
        $actionKey = sprintf(
            'site_builder.%s.%s',
            strtolower(trim($event->entityType)),
            strtolower(trim($event->action)),
        );

        $description = $event->summary
            ?? sprintf(
                'Site Builder %s %s (ID: %s).',
                $event->entityType,
                $event->action,
                $event->entityId !== null ? (string) $event->entityId : 'n/a',
            );

        $this->auditLogService->record(
            $event->actor,
            $actionKey,
            null,
            $description,
        );
    }
}
