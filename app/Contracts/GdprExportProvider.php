<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;

/**
 * Contract implemented by Track 2 / Track 4 Feature Packs to append user-owned
 * records and readable files into Blank Core's standalone GDPR self-service
 * ZIP export via `PackBridgeService::registerProvider('GdprExportProvider', ...)`.
 *
 * Security & privacy requirements for all implementations:
 * - Return strictly data owned by or directly concerning `$user`.
 * - Never include staff-only internal notes (e.g. `moderator_notes`, `is_internal_note`),
 *   protected security credentials, or other members' private PII.
 */
interface GdprExportProvider
{
    /**
     * Return the canonical lowercase section/package key used to namespace this
     * provider's exported JSON and files inside the archive (e.g. `rpg_simming`,
     * `story_library`, `correspondence_studio`, `training_academy`, `service_desk`).
     */
    public function exportSectionKey(): string;

    /**
     * Compile user-owned structured data and optional readable archive files
     * (e.g. Markdown/HTML story exports) for the given member.
     *
     * Returned shape:
     * - `data`: associative array written as `packages/{section_key}/data.json`
     * - `files`: map of relative archive paths (no `..` or leading `/`) to raw UTF-8 string contents,
     *            written under `packages/{section_key}/{relative_path}`
     *
     * @return array{
     *     data?: array<string, mixed>,
     *     files?: array<string, string>
     * }
     */
    public function exportForUser(User $user): array;
}
