<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserPasskey;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Compiles a portable, self-service GDPR "Export My Data & Stories" ZIP archive
 * for an authenticated member using PHP's native ZipArchive (zero extra packages).
 *
 * Strictly excludes password hashes, TOTP secrets, backup codes, passkey public keys,
 * protected security/moderation attributes, and staff-only internal notes.
 */
class GdprExportService
{
    private const TEMP_DIRECTORY = 'app/private/gdpr_exports';

    public function __construct(
        protected PackBridgeService $packBridgeService,
        protected ConfigurationService $configurations,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Determine whether self-service GDPR data exports are currently permitted.
     * Unconditionally disabled whenever `config('app.demo_mode')` is true.
     */
    public function isEnabled(): bool
    {
        return ! filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Build a temporary GDPR export ZIP archive for `$user` and return its
     * path, suggested download filename, byte size, and manifest summary.
     *
     * The caller (ProfileController) streams the archive with
     * `response()->download(...)->deleteFileAfterSend(true)` so zero stale
     * archives remain on shared hosting.
     *
     * @return array{
     *     path: string,
     *     filename: string,
     *     size_bytes: int,
     *     file_count: int,
     *     sections: list<string>
     * }
     *
     * @throws RuntimeException
     */
    public function buildArchiveForUser(User $user, ?string $ipAddress = null): array
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException(
                lexicon('msg_UserConfig_GdprExportDemoDisabled', 'Self-service data export is disabled in Demo Mode.')
            );
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException(
                lexicon('msg_UserConfig_GdprExportZipUnavailable', 'PHP ZipArchive extension is required to build a data export archive.')
            );
        }

        $entries = $this->collectArchiveEntries($user);
        $checksums = [];

        foreach ($entries as $archivePath => $contents) {
            $checksums[$archivePath] = hash('sha256', $contents);
        }

        $siteTitle = trim((string) $this->configurations->get('site_title', config('app.name', 'MOWS Engine')));
        if ($siteTitle === '') {
            $siteTitle = 'MOWS Engine';
        }

        $manifest = [
            'schema_version' => '1.0',
            'export_type' => 'gdpr_self_service_portability',
            'site_title' => $siteTitle,
            'site_url' => (string) config('app.url', ''),
            'exported_at' => now()->toIso8601String(),
            'user_id' => (int) $user->id,
            'file_count' => count($entries) + 1, // +1 for manifest.json itself
            'checksums_sha256' => $checksums,
        ];

        $entries['manifest.json'] = $this->encodeJson($manifest);
        ksort($entries);

        $tempDir = storage_path(self::TEMP_DIRECTORY);
        File::ensureDirectoryExists($tempDir);

        $uuid = Str::uuid()->toString();
        $zipPath = $tempDir.DIRECTORY_SEPARATOR.'gdpr_export_'.$user->id.'_'.$uuid.'.zip';

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(
                lexicon('msg_UserConfig_GdprExportCreateFailed', 'Unable to create your GDPR export archive.')
            );
        }

        try {
            foreach ($entries as $archivePath => $contents) {
                $normalisedPath = ltrim(str_replace('\\', '/', $archivePath), '/');
                if (! $zip->addFromString($normalisedPath, $contents)) {
                    throw new RuntimeException("Failed to write '{$normalisedPath}' into GDPR export archive.");
                }
            }
        } catch (Throwable $e) {
            $zip->close();
            if (is_file($zipPath)) {
                @unlink($zipPath);
            }

            throw new RuntimeException($e->getMessage(), 0, $e);
        }

        $zip->close();

        $sizeBytes = is_file($zipPath) ? (int) filesize($zipPath) : 0;
        $dateStamp = now()->format('Y-m-d');
        $slugSite = Str::slug($siteTitle) ?: 'site';
        $downloadFilename = "gdpr-data-export-{$slugSite}-{$dateStamp}.zip";

        $this->auditLogService->record(
            $user,
            'user.gdpr_exported',
            null,
            'Downloaded self-service GDPR data portability archive ('.count($entries).' files).',
            $ipAddress
        );

        return [
            'path' => $zipPath,
            'filename' => $downloadFilename,
            'size_bytes' => $sizeBytes,
            'file_count' => count($entries),
            'sections' => array_values(array_unique(array_map(
                static fn (string $path): string => explode('/', $path)[0],
                array_keys($entries)
            ))),
        ];
    }

    /**
     * Gather all Core datasets, frozen Track 2 fallbacks, and PackBridgeService
     * `GdprExportProvider` payloads into a flat `archive_path => raw_contents` map.
     *
     * @return array<string, string>
     */
    protected function collectArchiveEntries(User $user): array
    {
        $entries = [];

        // 1. Human-readable overview
        $entries['README.txt'] = $this->buildReadmeText($user);

        // 2. Core Account Identity (strictly excluding password hash & remember_token)
        $entries['core/account.json'] = $this->encodeJson([
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            'email' => (string) $user->email,
            'email_verified_at' => $user->email_verified_at instanceof CarbonInterface
                ? $user->email_verified_at->toIso8601String()
                : (is_string($user->email_verified_at) ? $user->email_verified_at : null),
            'roles' => $user->roles->pluck('name')->values()->all(),
            'created_at' => $user->created_at?->toIso8601String(),
            'updated_at' => $user->updated_at?->toIso8601String(),
        ]);

        // 3. Normalised User Preferences & Attributes (strictly excluding protected security/moderation keys)
        $safePreferences = array_filter(
            $user->getAttrsArray(),
            static fn (string $key): bool => ! User::isProtectedAttributeKey($key),
            ARRAY_FILTER_USE_KEY
        );
        $entries['core/preferences_and_attributes.json'] = $this->encodeJson($safePreferences);

        // 4. Non-Secret Security Posture Summary (no private keys, secrets, or backup codes)
        $entries['core/security_summary.json'] = $this->encodeJson(
            $user->passkeys
                ->map(static fn (mixed $passkey): array => $passkey instanceof UserPasskey ? $passkey->toSummaryArray() : [])
                ->filter(static fn (array $row): bool => $row !== [])
        );

        // 5. Submitted Content Reports (member-submitted only; staff internal notes stripped)
        $reports = $this->collectSubmittedContentReports($user);
        if ($reports !== []) {
            $entries['core/content_reports.json'] = $this->encodeJson($reports);
        }

        // 6. Media Attribution Credits uploaded by this member
        $mediaCredits = $this->collectMediaCredits($user);
        if ($mediaCredits !== []) {
            $entries['core/media_credits.json'] = $this->encodeJson($mediaCredits);
        }

        // 7. PackBridgeService::GdprExportProvider payloads (Track 2 / Track 4 packages)
        $providerSections = $this->packBridgeService->resolveGdprExportData($user);

        foreach ($providerSections as $sectionKey => $payload) {
            if ($payload['data'] !== []) {
                $entries["packages/{$sectionKey}/data.json"] = $this->encodeJson($payload['data']);
            }

            foreach ($payload['files'] as $relativePath => $fileContent) {
                $entries["packages/{$sectionKey}/{$relativePath}"] = $fileContent;
            }
        }

        // 8. Frozen Track 2 fallbacks (yield automatically once Track 2 providers claim these sections)
        // [FUTURE: Track 2 | rpg_simming] Remove fallback once rpg_simming registers its GdprExportProvider.
        if (! array_key_exists('rpg_simming', $providerSections)) {
            $personae = $this->collectOwnedPersonaeFallback($user);
            if ($personae !== []) {
                $entries['stories_and_personae/personae.json'] = $this->encodeJson($personae);
            }
        }

        // [FUTURE: Track 2 | story_library] Remove fallback once story_library registers its GdprExportProvider.
        if (! array_key_exists('story_library', $providerSections)) {
            $folios = $this->collectAuthoredFoliosFallback($user);
            if ($folios !== []) {
                $entries['stories_and_personae/folios.json'] = $this->encodeJson($folios);
            }
        }

        return $entries;
    }

    /**
     * Collect non-secret authentication and MFA posture metadata for the member.
     *
     * @return array<string, mixed>
     */
    protected function collectSecuritySummary(User $user): array
    {
        $passkeys = [];

        if (Schema::hasTable('user_passkeys')) {
            $passkeys = $user->passkeys()
                ->orderByDesc('created_at')
                ->get()
                ->map(static fn (UserPasskey $passkey): array => $passkey->toSummaryArray())
                ->values()
                ->all();
        }

        return [
            'has_local_password' => $user->hasLocalPassword(),
            'totp_mfa_enabled' => $user->hasTotpEnabled(),
            'totp_confirmed_at' => $user->totpConfirmedAt()?->toIso8601String(),
            'remaining_totp_backup_codes_count' => $user->remainingTotpBackupCodesCount(),
            'passkeys_count' => count($passkeys),
            'passkeys' => $passkeys,
        ];
    }

    /**
     * Collect content reports filed by this member while stripping staff-only notes.
     *
     * @return list<array<string, mixed>>
     */
    protected function collectSubmittedContentReports(User $user): array
    {
        if (! Schema::hasTable('content_reports')) {
            return [];
        }

        $ownerColumn = Schema::hasColumn('content_reports', 'reporter_user_id')
            ? 'reporter_user_id'
            : (Schema::hasColumn('content_reports', 'user_id') ? 'user_id' : null);

        if ($ownerColumn === null) {
            return [];
        }

        $selectColumns = array_values(array_filter(
            ['id', 'reportable_type', 'reportable_id', 'reason', 'details', 'status', 'created_at', 'updated_at'],
            static fn (string $col): bool => Schema::hasColumn('content_reports', $col)
        ));

        return DB::table('content_reports')
            ->where($ownerColumn, (int) $user->id)
            ->orderByDesc('created_at')
            ->get($selectColumns)
            ->map(static fn (object $row): array => (array) $row)
            ->values()
            ->all();
    }

    /**
     * Collect media attribution records uploaded by this member.
     *
     * @return list<array<string, mixed>>
     */
    protected function collectMediaCredits(User $user): array
    {
        if (! Schema::hasTable('media_credit')) {
            return [];
        }

        $ownerColumn = Schema::hasColumn('media_credit', 'uploaded_by_user_id')
            ? 'uploaded_by_user_id'
            : (Schema::hasColumn('media_credit', 'user_id') ? 'user_id' : null);

        if ($ownerColumn === null) {
            return [];
        }

        $selectColumns = array_values(array_filter(
            ['id', 'media_path', 'artist_name', 'source_url', 'licence_type', 'alt_text', 'created_at'],
            static fn (string $col): bool => Schema::hasColumn('media_credit', $col)
        ));

        return DB::table('media_credit')
            ->where($ownerColumn, (int) $user->id)
            ->orderByDesc('created_at')
            ->get($selectColumns)
            ->map(static fn (object $row): array => (array) $row)
            ->values()
            ->all();
    }

    /**
     * Frozen Track 2 fallback: export Personae owned by this member alongside their metadata.
     *
     * @return list<array<string, mixed>>
     */
    protected function collectOwnedPersonaeFallback(User $user): array
    {
        if (! Schema::hasTable('personae')) {
            return [];
        }

        $personae = DB::table('personae')
            ->where('user_id', (int) $user->id)
            ->orderBy('id')
            ->get();

        if ($personae->isEmpty()) {
            return [];
        }

        $metadataByPersona = [];
        if (Schema::hasTable('persona_metadata')) {
            $personaIds = $personae->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $metaRows = DB::table('persona_metadata')
                ->whereIn('persona_id', $personaIds)
                ->get(['persona_id', 'attribute_key', 'attribute_value']);

            foreach ($metaRows as $metaRow) {
                $key = (string) $metaRow->attribute_key;
                if (str_starts_with(strtolower($key), 'ai_') || str_starts_with(strtolower($key), 'moderation_')) {
                    continue;
                }
                $metadataByPersona[(int) $metaRow->persona_id][$key] = $metaRow->attribute_value;
            }
        }

        return $personae->map(static function (object $persona) use ($metadataByPersona): array {
            $id = (int) $persona->id;

            return [
                'id' => $id,
                'persona_name' => (string) ($persona->persona_name ?? ''),
                'persona_mode' => (string) ($persona->persona_mode ?? ''),
                'persona_status' => (string) ($persona->persona_status ?? ''),
                'primary_portrait_url' => $persona->primary_portrait_url ?? null,
                'metadata' => $metadataByPersona[$id] ?? [],
                'created_at' => $persona->created_at ?? null,
                'updated_at' => $persona->updated_at ?? null,
            ];
        })->values()->all();
    }

    /**
     * Frozen Track 2 fallback: export Folios authored by this member.
     *
     * @return list<array<string, mixed>>
     */
    protected function collectAuthoredFoliosFallback(User $user): array
    {
        if (! Schema::hasTable('folios')) {
            return [];
        }

        $selectColumns = array_values(array_filter(
            [
                'id',
                'volume_id',
                'active_persona_id',
                'folio_mode',
                'folio_status',
                'ic_day',
                'ic_time',
                'scene_location',
                'content_tier_l',
                'content_tier_s',
                'content_tier_v',
                'folio_text',
                'created_at',
                'updated_at',
            ],
            static fn (string $col): bool => Schema::hasColumn('folios', $col)
        ));

        return DB::table('folios')
            ->where('user_id', (int) $user->id)
            ->orderBy('id')
            ->get($selectColumns)
            ->map(static fn (object $row): array => (array) $row)
            ->values()
            ->all();
    }

    /**
     * Build a clear plain-text README describing the archive contents.
     */
    protected function buildReadmeText(User $user): string
    {
        $siteTitle = trim((string) $this->configurations->get('site_title', config('app.name', 'MOWS Engine')));

        return implode("\n", [
            "{$siteTitle} — Personal Data & Stories Export (GDPR Portability)",
            str_repeat('=', 64),
            'Exported At (UTC): '.now()->toIso8601String(),
            'Account ID: '.$user->id,
            'Display Name: '.$user->name,
            '',
            'Contents:',
            '- manifest.json                         : Archive metadata and per-file SHA-256 checksums.',
            '- core/account.json                     : Core account identity and assigned roles.',
            '- core/preferences_and_attributes.json  : Non-secret member preferences and profile attributes.',
            '- core/security_summary.json            : Non-secret passkey and MFA status summary.',
            '- core/content_reports.json             : Reports you submitted (when present).',
            '- core/media_credits.json               : Media attribution records you uploaded (when present).',
            '- packages/<pack_slug>/                 : Additional records exported by active Feature Packs.',
            '- stories_and_personae/                 : Owned Personae and authored Folios (when present).',
            '',
            'Security Notice:',
            'Password hashes, TOTP authenticator secrets, single-use backup codes, passkey',
            'cryptographic keys, and protected internal security attributes are intentionally',
            'excluded from this archive.',
            '',
        ]);
    }

    /**
     * Encode an array into readable, UTF-8-safe pretty-printed JSON.
     *
     * @param  array<mixed>  $data
     */
    protected function encodeJson(array $data): string
    {
        return (string) json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        )."\n";
    }
}
