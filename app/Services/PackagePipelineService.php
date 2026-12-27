<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Unified Blank Core ZIP ingestion pipeline strictly for Ed25519-signed
 * executable PHP Packages and Modules (Core Upgrades, Official Feature Packs,
 * executable Drop-In Modules, and Editor Add-Ons).
 *
 * Non-executable Skins, Starter-Pack Compendiums, and data manifests route
 * through `io_studio` drivers under the Zero Bespoke I/O Rule.
 */
class PackagePipelineService
{
    public const MAX_FILE_COUNT = 2500;

    public const MAX_SINGLE_FILE_BYTES = 15728640; // 15 MB

    public const MAX_TOTAL_BYTES = 67108864; // 64 MB

    public const SIGNATURE_FILENAME = 'package.sig';

    /**
     * Supported package manifest filenames at archive root.
     *
     * @var list<string>
     */
    public const MANIFEST_FILENAMES = [
        'pack_manifest.json',
        'pack.json',
    ];

    /**
     * File extensions considered executable PHP code requiring Ed25519 verification.
     *
     * @var list<string>
     */
    private const EXECUTABLE_EXTENSIONS = [
        'php',
        'phtml',
        'phar',
    ];

    public function __construct(
        protected Ed25519EnvelopeService $ed25519Service,
        protected SvgSanitisationService $svgSanitiser,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Stage a ZIP archive into `storage/app/private/staging/{uuid}/`, enforcing
     * Zip Slip protection, forward-slash path normalisation, Zip Bomb caps,
     * SVG sanitisation, and Ed25519 + SHA-256 signature verification.
     *
     * @return array{
     *     staging_path: string,
     *     manifest_file: string,
     *     manifest: array<string, mixed>,
     *     signed: bool,
     *     contains_php: bool,
     *     file_count: int,
     *     total_bytes: int
     * }
     *
     * @throws RuntimeException|ValidationException
     */
    public function stageAndValidate(
        string $zipPath,
        int $maxFileCount = self::MAX_FILE_COUNT,
        int $maxSingleFileBytes = self::MAX_SINGLE_FILE_BYTES,
        int $maxTotalBytes = self::MAX_TOTAL_BYTES
    ): array {
        if (! is_file($zipPath) || ! is_readable($zipPath)) {
            throw new RuntimeException('Package archive could not be read.');
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to process package archives.');
        }

        $stagingPath = storage_path('app/private/staging/'.Str::uuid()->toString());
        File::ensureDirectoryExists($stagingPath);

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            File::deleteDirectory($stagingPath);
            throw new RuntimeException('Failed to open package ZIP archive.');
        }

        $zipOpen = true;

        try {
            $extracted = $this->extractSafelyToStaging(
                $zip,
                $stagingPath,
                $maxFileCount,
                $maxSingleFileBytes,
                $maxTotalBytes
            );

            $zip->close();
            $zipOpen = false;

            // Sanitise all SVG assets inside the staged package before verification
            $this->svgSanitiser->sanitiseDirectory($stagingPath, 'package');

            [$manifestFile, $manifestRaw, $manifest] = $this->readManifest($stagingPath);

            $signed = $this->verifySignatureAndChecksums(
                $stagingPath,
                $manifestFile,
                $manifestRaw,
                $manifest,
                $extracted['contains_php']
            );

            return [
                'staging_path' => $stagingPath,
                'manifest_file' => $manifestFile,
                'manifest' => $manifest,
                'signed' => $signed,
                'contains_php' => $extracted['contains_php'],
                'file_count' => $extracted['file_count'],
                'total_bytes' => $extracted['total_bytes'],
            ];
        } catch (Throwable $e) {
            if ($zipOpen) {
                $zip->close();
            }
            File::deleteDirectory($stagingPath);

            throw $e;
        }
    }

    /**
     * Clean up a staged directory once installation completes or is aborted.
     */
    public function cleanupStaging(string $stagingPath): void
    {
        if ($stagingPath !== '' && is_dir($stagingPath)) {
            File::deleteDirectory($stagingPath);
        }
    }

    /**
     * Atomically swap a validated staged package into `$targetDirectory` with
     * maintenance-mode protection, automatic `.bak_{uuid}` rollback on failure,
     * optional additive migrations, guarded `opcache_reset()`, and audit logging.
     *
     * @param  array<string, mixed>  $stagedResult  Return value from stageAndValidate()
     * @param  callable(string): void|null  $postSwapHook  Optional post-swap verification or registration callback
     * @return array{
     *     installed_path: string,
     *     pack_slug: string,
     *     signed: bool,
     *     opcache_reset: bool
     * }
     *
     * @throws RuntimeException|Throwable
     */
    public function installStagedPackage(
        array $stagedResult,
        string $targetDirectory,
        ?User $actor = null,
        bool $toggleMaintenance = true,
        bool $runMigrations = false,
        ?callable $postSwapHook = null
    ): array {
        $stagingPath = (string) ($stagedResult['staging_path'] ?? '');
        if ($stagingPath === '' || ! is_dir($stagingPath)) {
            throw new RuntimeException('Staged package directory does not exist.');
        }

        // [FUTURE: Track 1 | DatabaseBackupService] Verify preceding-AJAX SQL snapshot_token before DDL migrations here.
        $packSlug = (string) ($stagedResult['manifest']['pack_slug'] ?? basename($targetDirectory));
        $parentDir = dirname($targetDirectory);
        File::ensureDirectoryExists($parentDir);

        $backupDirectory = null;
        $swapped = false;
        $enteredMaintenance = false;

        if ($toggleMaintenance && ! app()->isDownForMaintenance()) {
            Artisan::call('down');
            $enteredMaintenance = true;
        }

        try {
            if (is_dir($targetDirectory)) {
                $backupDirectory = $targetDirectory.'.bak_'.Str::uuid()->toString();
                if (! @rename($targetDirectory, $backupDirectory)) {
                    throw new RuntimeException("Failed to create atomic backup for target directory: {$targetDirectory}");
                }
            }

            if (! @rename($stagingPath, $targetDirectory)) {
                throw new RuntimeException("Failed to swap staged package into target directory: {$targetDirectory}");
            }

            $swapped = true;

            if ($runMigrations) {
                Artisan::call('migrate', ['--force' => true]);
            }

            // [FUTURE: Track 1 | FeaturePackLoaderService] Register installed_packs record and seed pack Spatie permissions here.
            if ($postSwapHook !== null) {
                $postSwapHook($targetDirectory);
            }

            $this->clearFrameworkManifestCaches();
            $opcacheReset = $this->resetOpcacheSafely();

            if ($backupDirectory !== null && is_dir($backupDirectory)) {
                File::deleteDirectory($backupDirectory);
            }

            $this->auditLogService->record(
                $actor,
                'package.installed',
                null,
                "Installed package '{$packSlug}' (signed: ".(! empty($stagedResult['signed']) ? 'yes' : 'no').').'
            );

            return [
                'installed_path' => $targetDirectory,
                'pack_slug' => $packSlug,
                'signed' => (bool) ($stagedResult['signed'] ?? false),
                'opcache_reset' => $opcacheReset,
            ];
        } catch (Throwable $e) {
            if ($swapped && is_dir($targetDirectory)) {
                File::deleteDirectory($targetDirectory);
            }

            if ($backupDirectory !== null && is_dir($backupDirectory)) {
                @rename($backupDirectory, $targetDirectory);
            }

            $this->cleanupStaging($stagingPath);

            throw $e;
        } finally {
            if ($enteredMaintenance && app()->isDownForMaintenance()) {
                Artisan::call('up');
            }
        }
    }

    /**
     * Clear cached route and config manifests after a package swap if present.
     */
    protected function clearFrameworkManifestCaches(): void
    {
        try {
            if (app()->routesAreCached()) {
                Artisan::call('route:clear');
            }

            if (app()->configurationIsCached()) {
                Artisan::call('config:clear');
            }
        } catch (Throwable) {
            // Non-fatal on restricted shared hosts
        }
    }

    /**
     * Reset PHP OPcache safely when available on the host.
     */
    public function resetOpcacheSafely(): bool
    {
        if (! function_exists('opcache_reset')) {
            return false;
        }

        try {
            return (bool) @opcache_reset();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Normalise and validate an archive entry path, blocking Zip Slip traversal,
     * null bytes, leading slashes, and Windows drive prefixes.
     *
     * @throws RuntimeException
     */
    public function normaliseAndValidateEntryPath(string $rawPath): string
    {
        if (str_contains($rawPath, "\0")) {
            throw new RuntimeException('Archive entry contains an illegal null byte.');
        }

        $normalised = str_replace('\\', '/', $rawPath);

        if (str_starts_with($normalised, '/') || preg_match('/^[a-zA-Z]:/', $normalised)) {
            throw new RuntimeException("Archive entry uses a forbidden absolute path: {$rawPath}");
        }

        $segments = explode('/', $normalised);
        foreach ($segments as $segment) {
            if ($segment === '..') {
                throw new RuntimeException("Archive entry attempts path traversal (Zip Slip): {$rawPath}");
            }
        }

        return ltrim($normalised, '/');
    }

    /**
     * Stream-extract all entries into the staging directory while enforcing
     * Zip Slip and Zip Bomb ceilings.
     *
     * @return array{file_count: int, total_bytes: int, contains_php: bool}
     *
     * @throws RuntimeException
     */
    protected function extractSafelyToStaging(
        ZipArchive $zip,
        string $stagingPath,
        int $maxFileCount,
        int $maxSingleFileBytes,
        int $maxTotalBytes
    ): array {
        $entryCount = $zip->numFiles;
        if ($entryCount > $maxFileCount) {
            throw new RuntimeException("Archive exceeds maximum allowed file count ({$maxFileCount}).");
        }

        $fileCount = 0;
        $totalBytes = 0;
        $containsPhp = false;

        for ($i = 0; $i < $entryCount; $i++) {
            $rawName = (string) $zip->getNameIndex($i);
            $safeRelativePath = $this->normaliseAndValidateEntryPath($rawName);

            if ($safeRelativePath === '' || str_ends_with($safeRelativePath, '/')) {
                continue;
            }

            $fileCount++;
            if ($fileCount > $maxFileCount) {
                throw new RuntimeException("Archive exceeds maximum allowed file count ({$maxFileCount}).");
            }

            $ext = strtolower(pathinfo($safeRelativePath, PATHINFO_EXTENSION));
            if (in_array($ext, self::EXECUTABLE_EXTENSIONS, true)) {
                $containsPhp = true;
            }

            $targetPath = $stagingPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $safeRelativePath);
            File::ensureDirectoryExists(dirname($targetPath));

            $stream = $zip->getStream($rawName);
            if (! is_resource($stream)) {
                throw new RuntimeException("Unable to read stream for archive entry: {$safeRelativePath}");
            }

            $out = fopen($targetPath, 'wb');
            if (! is_resource($out)) {
                fclose($stream);
                throw new RuntimeException("Unable to write staged file: {$safeRelativePath}");
            }

            $entryBytes = 0;
            try {
                while (! feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false) {
                        throw new RuntimeException("Read error while extracting: {$safeRelativePath}");
                    }

                    $chunkLen = strlen($chunk);
                    $entryBytes += $chunkLen;
                    $totalBytes += $chunkLen;

                    if ($entryBytes > $maxSingleFileBytes) {
                        throw new RuntimeException("Archive entry exceeds single-file size limit ({$safeRelativePath}).");
                    }

                    if ($totalBytes > $maxTotalBytes) {
                        throw new RuntimeException('Archive exceeds maximum total uncompressed size limit.');
                    }

                    fwrite($out, $chunk);
                }
            } finally {
                fclose($stream);
                fclose($out);
            }
        }

        return [
            'file_count' => $fileCount,
            'total_bytes' => $totalBytes,
            'contains_php' => $containsPhp,
        ];
    }

    /**
     * Locate, read, and decode the root package manifest JSON.
     *
     * @return array{0: string, 1: string, 2: array<string, mixed>}
     *
     * @throws RuntimeException
     */
    protected function readManifest(string $stagingPath): array
    {
        foreach (self::MANIFEST_FILENAMES as $filename) {
            $fullPath = $stagingPath.DIRECTORY_SEPARATOR.$filename;
            if (is_file($fullPath)) {
                $raw = (string) file_get_contents($fullPath);
                $decoded = json_decode($raw, true);

                if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                    throw new RuntimeException("Package manifest ({$filename}) contains invalid JSON.");
                }

                return [$filename, $raw, $decoded];
            }
        }

        throw new RuntimeException('Package archive is missing a root pack_manifest.json or pack.json file.');
    }

    /**
     * Verify `package.sig` via Ed25519 and validate per-file SHA-256 checksums.
     * Blocks unsigned executable PHP ZIPs unless `config('app.allow_unsigned_zips')` is true.
     *
     * @param  array<string, mixed>  $manifest
     *
     * @throws RuntimeException
     */
    protected function verifySignatureAndChecksums(
        string $stagingPath,
        string $manifestFile,
        string $manifestRaw,
        array $manifest,
        bool $containsPhp
    ): bool {
        $sigPath = $stagingPath.DIRECTORY_SEPARATOR.self::SIGNATURE_FILENAME;
        $hasSignatureFile = is_file($sigPath);

        if (! $hasSignatureFile) {
            if ($containsPhp && ! filter_var(config('app.allow_unsigned_zips', false), FILTER_VALIDATE_BOOLEAN)) {
                throw new RuntimeException(
                    'Unsigned executable PHP packages are blocked. Enable ALLOW_UNSIGNED_ZIPS=true in .env only for trusted local testing.'
                );
            }

            return false;
        }

        $base64Sig = trim((string) file_get_contents($sigPath));
        if (! $this->ed25519Service->verifyDetached($manifestRaw, $base64Sig)) {
            throw new RuntimeException('Package Ed25519 signature verification failed.');
        }

        // Verify per-file SHA-256 checksums declared in the signed manifest
        $checksums = $manifest['checksums'] ?? null;
        if (! is_array($checksums) || empty($checksums)) {
            throw new RuntimeException('Signed package manifest is missing required per-file SHA-256 checksums.');
        }

        foreach ($checksums as $relativePath => $expectedHash) {
            $safePath = $this->normaliseAndValidateEntryPath((string) $relativePath);
            $fullPath = $stagingPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $safePath);

            if (! is_file($fullPath)) {
                throw new RuntimeException("Manifest checksum references missing file: {$safePath}");
            }

            $actualHash = hash_file('sha256', $fullPath);
            if (! is_string($actualHash) || ! hash_equals(strtolower(trim((string) $expectedHash)), strtolower($actualHash))) {
                throw new RuntimeException("SHA-256 checksum mismatch for staged file: {$safePath}");
            }
        }

        // Reject any unlisted executable PHP files not covered by the signed checksums map
        $normalisedChecksumKeys = array_flip(array_map(
            fn (string $path): string => $this->normaliseAndValidateEntryPath($path),
            array_keys($checksums)
        ));

        foreach (File::allFiles($stagingPath) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if ($relative === $manifestFile || $relative === self::SIGNATURE_FILENAME) {
                continue;
            }

            $ext = strtolower($file->getExtension());
            if (in_array($ext, self::EXECUTABLE_EXTENSIONS, true) && ! isset($normalisedChecksumKeys[$relative])) {
                throw new RuntimeException("Unlisted executable PHP file rejected: {$relative}");
            }
        }

        return true;
    }
}
