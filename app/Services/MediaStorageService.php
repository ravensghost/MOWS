<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MediaCredit;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Blank Core Module 8 unified media storage, optimisation, attribution,
 * and Dual-Zone Private Storage engine (zero AI dependency).
 *
 * Abstracts local shared-hosting storage (/public/images/ + storage/app/private/media/)
 * and S3-compatible object storage (AWS S3, Cloudflare R2, Backblaze B2),
 * enforces <100 KB .webp encoding via Intervention Image v4, maintains the
 * canonical media_credit ledger, and exposes null-safe PackBridgeService seams.
 */
class MediaStorageService
{
    public const DRIVER_LOCAL = 'local';

    public const DRIVER_S3 = 's3';

    public const TARGET_WEBP_MAX_BYTES = 102400; // 100 KB

    public const DEFAULT_MAX_DIMENSION = 2048;

    public const DEFAULT_LOCAL_QUOTA_MB = 500;

    public const PRIVATE_TEMP_URL_MINUTES = 5;

    /**
     * Quality ladder stepped down until raster output fits under 100 KB.
     *
     * @var list<int>
     */
    private const WEBP_QUALITY_STEPS = [82, 72, 62, 52, 42, 32];

    public function __construct(
        protected ConfigurationService $configurations,
        protected SvgSanitisationService $svgSanitiser,
        protected SafeUrlFetcherService $safeUrlFetcher,
        protected PackBridgeService $packBridge,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Return the active media storage driver ('local' or 's3').
     */
    public function activeDriver(): string
    {
        $driver = strtolower(trim((string) $this->configurations->get('media_storage_driver', self::DRIVER_LOCAL)));

        return $driver === self::DRIVER_S3 ? self::DRIVER_S3 : self::DRIVER_LOCAL;
    }

    /**
     * Check whether the active PHP image runtime supports WebP encoding.
     */
    public function supportsWebp(): bool
    {
        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            $formats = @\Imagick::queryFormats('WEBP');
            if (is_array($formats) && in_array('WEBP', $formats, true)) {
                return true;
            }
        }

        return function_exists('imagewebp');
    }

    /**
     * Store an uploaded image or SVG into either the Public Zone or Dual-Zone Private Storage,
     * optimising raster assets to <100 KB .webp and recording canonical media_credit attribution.
     *
     * @param  array<string, mixed>  $creditData
     * @param  array<string, mixed>  $options
     * @return array{
     *     path: string,
     *     url: string,
     *     is_private: bool,
     *     mime: string,
     *     size: int,
     *     driver: string,
     *     credit: MediaCredit
     * }
     */
    public function storeUploadedMedia(
        UploadedFile $file,
        string $directory = 'general',
        bool $isPrivate = false,
        ?string $ownerScope = null,
        int|string|null $recordId = null,
        ?User $uploader = null,
        array $creditData = [],
        array $options = []
    ): array {
        $baseName = $this->generateSafeFilename($options['prefix'] ?? 'media');

        if ($this->svgSanitiser->isSvg($file)) {
            $cleanSvg = $this->svgSanitiser->sanitiseUploadedFile($file, (string) ($options['field'] ?? 'file'));
            $filename = $baseName.'.svg';

            return $this->persistBytes(
                bytes: $cleanSvg,
                filename: $filename,
                mime: 'image/svg+xml',
                directory: $directory,
                isPrivate: $isPrivate,
                ownerScope: $ownerScope,
                recordId: $recordId,
                uploader: $uploader,
                creditData: $creditData
            );
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw new RuntimeException('Uploaded media file could not be read from temporary storage.');
        }

        $rawBytes = (string) file_get_contents($realPath);
        $optimised = $this->optimiseRasterBytes(
            rawBytes: $rawBytes,
            sourcePathForFocalHook: $realPath,
            options: $options
        );

        return $this->persistBytes(
            bytes: $optimised['bytes'],
            filename: $baseName.'.'.$optimised['extension'],
            mime: $optimised['mime'],
            directory: $directory,
            isPrivate: $isPrivate,
            ownerScope: $ownerScope,
            recordId: $recordId,
            uploader: $uploader,
            creditData: $creditData
        );
    }

    /**
     * Fetch a raster image from an external URL via Blank Core's SSRF-safe fetcher,
     * strip EXIF metadata, re-encode to <100 KB .webp, and store strictly in Dual-Zone Private Storage.
     *
     * @param  array<string, mixed>  $creditData
     * @param  array<string, mixed>  $options
     * @return array{
     *     path: string,
     *     url: string,
     *     is_private: bool,
     *     mime: string,
     *     size: int,
     *     driver: string,
     *     source_url: string,
     *     credit: MediaCredit
     * }
     */
    public function importFromExternalUrl(
        string $externalUrl,
        string $ownerScope = 'core',
        int|string $recordId = 0,
        ?User $uploader = null,
        array $creditData = [],
        array $options = []
    ): array {
        $fetched = $this->safeUrlFetcher->fetchImage($externalUrl);
        $optimised = $this->optimiseRasterBytes(
            rawBytes: $fetched['body'],
            sourcePathForFocalHook: null,
            options: $options
        );

        $baseName = $this->generateSafeFilename($options['prefix'] ?? 'import');

        $stored = $this->persistBytes(
            bytes: $optimised['bytes'],
            filename: $baseName.'.'.$optimised['extension'],
            mime: $optimised['mime'],
            directory: 'imports',
            isPrivate: true,
            ownerScope: $ownerScope,
            recordId: $recordId,
            uploader: $uploader,
            creditData: array_merge($creditData, [
                'source_url' => $fetched['final_url'],
            ])
        );

        return array_merge($stored, [
            'source_url' => $fetched['final_url'],
        ]);
    }

    /**
     * Optimise raw raster image bytes (JPEG, PNG, WebP, GIF, BMP) via Intervention Image v4:
     * strips EXIF by re-encoding, applies optional focal-point smart-crop via PackBridgeService,
     * scales down oversized dimensions, and targets <100 KB .webp (with graceful fallback).
     *
     * @param  array<string, mixed>  $options
     * @return array{bytes: string, extension: string, mime: string, size: int}
     */
    public function optimiseRasterBytes(
        string $rawBytes,
        ?string $sourcePathForFocalHook = null,
        array $options = []
    ): array {
        $maxDimension = max(64, (int) ($options['max_dimension'] ?? self::DEFAULT_MAX_DIMENSION));
        $maxBytes = max(10240, (int) ($options['max_bytes'] ?? self::TARGET_WEBP_MAX_BYTES));

        $manager = $this->createImageManager();
        $image = $manager->decodeBinary($rawBytes);

        // Optional focal-point smart-crop resolved cleanly via PackBridgeService (zero AiCore import)
        if (
            $sourcePathForFocalHook !== null
            && isset($options['crop_width'], $options['crop_height'])
        ) {
            $focal = $this->packBridge->resolveMediaFocalPoint(
                $sourcePathForFocalHook,
                is_array($options['focal_context'] ?? null) ? $options['focal_context'] : []
            );

            $targetW = max(1, (int) $options['crop_width']);
            $targetH = max(1, (int) $options['crop_height']);

            if ($focal !== null) {
                $cropW = min($image->width(), $focal['width'] ?? $targetW);
                $cropH = min($image->height(), $focal['height'] ?? $targetH);
                $offsetX = max(0, min($image->width() - $cropW, $focal['x'] - (int) floor($cropW / 2)));
                $offsetY = max(0, min($image->height() - $cropH, $focal['y'] - (int) floor($cropH / 2)));

                $image->crop($cropW, $cropH, $offsetX, $offsetY);
            }
        }

        $image->scaleDown(width: $maxDimension, height: $maxDimension);

        if ($this->supportsWebp()) {
            $encodedBytes = '';

            foreach (self::WEBP_QUALITY_STEPS as $quality) {
                $encodedBytes = $image->encode(new WebpEncoder(quality: $quality))->toString();
                if (strlen($encodedBytes) <= $maxBytes) {
                    break;
                }
            }

            // If still over budget on a very large image, scale down once more at minimum quality
            if (strlen($encodedBytes) > $maxBytes && ($image->width() > 1024 || $image->height() > 1024)) {
                $image->scaleDown(width: 1024, height: 1024);
                $encodedBytes = $image->encode(new WebpEncoder(quality: 52))->toString();
            }

            return [
                'bytes' => $encodedBytes,
                'extension' => 'webp',
                'mime' => 'image/webp',
                'size' => strlen($encodedBytes),
            ];
        }

        // Graceful fallback when PHP GD is compiled without WebP support
        $fallbackBytes = $image->encode(new JpegEncoder(quality: 80))->toString();

        return [
            'bytes' => $fallbackBytes,
            'extension' => 'jpg',
            'mime' => 'image/jpeg',
            'size' => strlen($fallbackBytes),
        ];
    }

    /**
     * Flatten transparent artwork onto an opaque background colour and resize to a square PNG
     * (used for 180x180 iOS apple-touch-icon generation so transparent pixels never turn black).
     */
    public function encodeFlattenedPng(string $rawBytes, int $size = 180, string $backgroundHex = '#0f172a'): string
    {
        $cleanHex = preg_match('/^#[0-9a-fA-F]{6}/', trim($backgroundHex), $matches) === 1
            ? $matches[0]
            : '#0f172a';

        $manager = $this->createImageManager();
        $canvas = $manager->createImage($size, $size)->fill($cleanHex);
        $icon = $manager->decodeBinary($rawBytes)->scaleDown(width: $size, height: $size);

        $canvas->insert($icon, alignment: 'center');

        return $canvas->encode(new PngEncoder)->toString();
    }

    /**
     * Resolve a stored media path into its public asset URL, S3 URL, or permission-gated /media/secure/* route.
     */
    public function url(?string $path, bool $isLocked = false): string
    {
        $trimmed = trim((string) $path);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $trimmed) === 1) {
            return $trimmed;
        }

        $normalised = ltrim(str_replace('\\', '/', $trimmed), '/');

        if ($isLocked || $this->isPrivateMediaPath($normalised)) {
            $privateKey = $this->stripPrivatePrefix($normalised);

            return url('/media/secure/'.$privateKey);
        }

        if (str_starts_with($trimmed, '/')) {
            return $trimmed;
        }

        if ($this->activeDriver() === self::DRIVER_S3) {
            $publicBaseUrl = rtrim((string) $this->configurations->get('media_s3_url', ''), '/');
            if ($publicBaseUrl !== '') {
                return $publicBaseUrl.'/'.$normalised;
            }

            try {
                return $this->s3Disk()->url($normalised);
            } catch (Throwable) {
                return asset($normalised);
            }
        }

        return asset($normalised);
    }

    /**
     * Build the HTTP response for an authorised Dual-Zone Private Storage request:
     * - Local disk: streams via Storage::response() with Cache-Control: private, no-store
     * - S3/R2/B2: 302 redirects to a short-lived signed temporaryUrl() (5-minute TTL)
     */
    public function buildPrivateResponse(string $normalisedPrivatePath): StreamedResponse|RedirectResponse|null
    {
        $relative = $this->stripPrivatePrefix($normalisedPrivatePath);

        if ($this->activeDriver() === self::DRIVER_S3) {
            $s3Key = 'private/media/'.$relative;
            $disk = $this->s3Disk();

            if (! $disk->exists($s3Key)) {
                return null;
            }

            $signedUrl = $disk->temporaryUrl(
                $s3Key,
                now()->addMinutes(self::PRIVATE_TEMP_URL_MINUTES)
            );

            return redirect()->away($signedUrl, 302, [
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        $localKey = 'media/'.$relative;
        $localDisk = Storage::disk('local');

        if (! $localDisk->exists($localKey)) {
            return null;
        }

        return $localDisk->response($localKey, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Upsert a canonical media_credit ledger entry for a stored media URI.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function recordCredit(string $mediaUri, array $attributes = [], ?User $uploader = null): MediaCredit
    {
        $normalisedUri = ltrim(str_replace('\\', '/', trim($mediaUri)), '/');

        return MediaCredit::updateOrCreate(
            ['media_uri' => $normalisedUri],
            [
                'uploaded_by_user_id' => $attributes['uploaded_by_user_id'] ?? $uploader?->id,
                'persona_id' => $attributes['persona_id'] ?? null,
                'persona_name' => $attributes['persona_name'] ?? null,
                'face' => $attributes['face'] ?? null,
                'body' => $attributes['body'] ?? null,
                'background' => $attributes['background'] ?? null,
                'art_style' => $attributes['art_style'] ?? null,
                'source_url' => $attributes['source_url'] ?? null,
                'credit_notes' => $attributes['credit_notes'] ?? null,
                'alt_text' => $attributes['alt_text'] ?? null,
                'credit_status' => (string) ($attributes['credit_status'] ?? MediaCredit::STATUS_USER_PROVIDED),
                'is_private' => (bool) ($attributes['is_private'] ?? $this->isPrivateMediaPath($normalisedUri)),
            ]
        );
    }

    /**
     * Delete a media file from the active driver and prune its matching media_credit record.
     */
    public function deleteMediaAndCredit(string $mediaUri, ?User $actor = null): bool
    {
        $normalised = ltrim(str_replace('\\', '/', trim($mediaUri)), '/');
        if ($normalised === '' || str_contains($normalised, '..') || str_contains($normalised, "\0")) {
            return false;
        }

        $deletedFile = false;
        $isPrivate = $this->isPrivateMediaPath($normalised);

        if ($this->activeDriver() === self::DRIVER_S3) {
            $disk = $this->s3Disk();
            if ($disk->exists($normalised)) {
                $deletedFile = $disk->delete($normalised);
            }
        } elseif ($isPrivate) {
            $localKey = 'media/'.$this->stripPrivatePrefix($normalised);
            if (Storage::disk('local')->exists($localKey)) {
                $deletedFile = Storage::disk('local')->delete($localKey);
            }
        } else {
            $absolute = public_path($normalised);
            if (is_file($absolute)) {
                $deletedFile = File::delete($absolute);
            }
        }

        $deletedCreditCount = MediaCredit::where('media_uri', $normalised)->delete();

        if (($deletedFile || $deletedCreditCount > 0) && $actor !== null) {
            $this->auditLogService->record(
                $actor,
                'media.deleted',
                null,
                "Deleted media asset '{$normalised}'."
            );
        }

        return $deletedFile || $deletedCreditCount > 0;
    }

    /**
     * Return all media_credit records cached as plain PHP arrays (Laravel 13 & Redis cache-safe).
     *
     * @return list<array<string, mixed>>
     */
    public function getCachedCredits(): array
    {
        $cached = Cache::rememberForever(MediaCredit::CACHE_KEY, static function (): array {
            return MediaCredit::query()
                ->orderByDesc('id')
                ->get()
                ->toArray();
        });

        return is_array($cached) ? array_values($cached) : [];
    }

    /**
     * Calculate local media disk usage (public/images + storage/app/private/media)
     * against the configured site-wide MB quota ceiling.
     *
     * @return array{
     *     used_bytes: int,
     *     used_mb: float,
     *     quota_mb: int,
     *     percent_used: float,
     *     status: 'nominal'|'warning'|'critical',
     *     file_count: int
     * }
     */
    public function getLocalQuotaSummary(): array
    {
        $quotaMb = max(50, (int) $this->configurations->get('media_local_quota_mb', self::DEFAULT_LOCAL_QUOTA_MB));
        $directories = [
            public_path('images'),
            storage_path('app/private/media'),
        ];

        $usedBytes = 0;
        $fileCount = 0;

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $fileInfo) {
                if ($fileInfo->isFile()) {
                    $usedBytes += (int) $fileInfo->getSize();
                    $fileCount++;
                }
            }
        }

        $usedMb = round($usedBytes / 1048576, 2);
        $percentUsed = $quotaMb > 0 ? round(($usedMb / $quotaMb) * 100, 1) : 0.0;

        $status = 'nominal';
        if ($percentUsed >= 90.0) {
            $status = 'critical';
        } elseif ($percentUsed >= 80.0) {
            $status = 'warning';
        }

        return [
            'used_bytes' => $usedBytes,
            'used_mb' => $usedMb,
            'quota_mb' => $quotaMb,
            'percent_used' => $percentUsed,
            'status' => $status,
            'file_count' => $fileCount,
        ];
    }

    /**
     * Test connectivity to the active storage driver (local writability or S3 bucket write/delete probe).
     *
     * @return array{ok: bool, driver: string, message: string}
     */
    public function testConnection(): array
    {
        $driver = $this->activeDriver();

        if ($driver === self::DRIVER_LOCAL) {
            $publicOk = is_dir(public_path('images')) && is_writable(public_path('images'));
            File::ensureDirectoryExists(storage_path('app/private/media'));
            $privateOk = is_writable(storage_path('app/private/media'));

            if ($publicOk && $privateOk) {
                return [
                    'ok' => true,
                    'driver' => self::DRIVER_LOCAL,
                    'message' => lexicon('msg_Media_LocalConnectionOk', 'Local public and private media directories are writable.'),
                ];
            }

            return [
                'ok' => false,
                'driver' => self::DRIVER_LOCAL,
                'message' => lexicon('msg_Media_LocalConnectionFailed', 'One or more local media directories are not writable.'),
            ];
        }

        try {
            $disk = $this->s3Disk();
            $probeKey = 'private/media/core/0/_connection_probe_'.Str::random(8).'.txt';
            $disk->put($probeKey, 'ok');
            $disk->delete($probeKey);

            return [
                'ok' => true,
                'driver' => self::DRIVER_S3,
                'message' => lexicon('msg_Media_S3ConnectionOk', 'S3-compatible object storage connection succeeded.'),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'driver' => self::DRIVER_S3,
                'message' => lexicon('msg_Media_S3ConnectionFailed', 'S3-compatible storage connection failed: ').$e->getMessage(),
            ];
        }
    }

    /**
     * Determine whether a normalised media path resides in Dual-Zone Private Storage.
     */
    public function isPrivateMediaPath(string $normalisedPath): bool
    {
        return str_starts_with($normalisedPath, 'private/media/')
            || str_starts_with($normalisedPath, 'media/secure/');
    }

    /**
     * Strip leading private prefixes so path segments resolve cleanly to `{owner_scope}/{record_id}/{filename}`.
     */
    public function stripPrivatePrefix(string $normalisedPath): string
    {
        $clean = ltrim(str_replace('\\', '/', trim($normalisedPath)), '/');

        if (str_starts_with($clean, 'private/media/')) {
            return substr($clean, strlen('private/media/'));
        }

        if (str_starts_with($clean, 'media/secure/')) {
            return substr($clean, strlen('media/secure/'));
        }

        return $clean;
    }

    /**
     * Persist validated binary bytes into the active Public or Private zone and log media_credit.
     *
     * @param  array<string, mixed>  $creditData
     * @return array{
     *     path: string,
     *     url: string,
     *     is_private: bool,
     *     mime: string,
     *     size: int,
     *     driver: string,
     *     credit: MediaCredit
     * }
     */
    protected function persistBytes(
        string $bytes,
        string $filename,
        string $mime,
        string $directory,
        bool $isPrivate,
        ?string $ownerScope,
        int|string|null $recordId,
        ?User $uploader,
        array $creditData
    ): array {
        $driver = $this->activeDriver();

        if ($isPrivate) {
            $safeScope = $this->sanitisePathSegment($ownerScope ?? 'core', 'core');
            $safeRecordId = $this->sanitisePathSegment((string) ($recordId ?? '0'), '0');
            $relativePrivate = "{$safeScope}/{$safeRecordId}/{$filename}";
            $canonicalUri = 'private/media/'.$relativePrivate;

            if ($driver === self::DRIVER_S3) {
                $this->s3Disk()->put($canonicalUri, $bytes, ['visibility' => 'private']);
            } else {
                Storage::disk('local')->put('media/'.$relativePrivate, $bytes);
            }
        } else {
            $safeDir = $this->sanitiseDirectoryPath($directory);
            $canonicalUri = 'images/'.($safeDir !== '' ? $safeDir.'/' : '').$filename;

            if ($driver === self::DRIVER_S3) {
                $this->s3Disk()->put($canonicalUri, $bytes, ['visibility' => 'public']);
            } else {
                $absolutePath = public_path($canonicalUri);
                File::ensureDirectoryExists(dirname($absolutePath));
                File::put($absolutePath, $bytes);
            }
        }

        $credit = $this->recordCredit(
            mediaUri: $canonicalUri,
            attributes: array_merge($creditData, ['is_private' => $isPrivate]),
            uploader: $uploader
        );

        return [
            'path' => $canonicalUri,
            'url' => $this->url($canonicalUri, $isPrivate),
            'is_private' => $isPrivate,
            'mime' => $mime,
            'size' => strlen($bytes),
            'driver' => $driver,
            'credit' => $credit,
        ];
    }

    /**
     * Build an on-demand S3-compatible disk from Global Configurations (with decrypted secret).
     */
    protected function s3Disk(): Filesystem
    {
        $rawSecret = (string) $this->configurations->get('media_s3_secret', '');
        $secret = $rawSecret;

        if ($rawSecret !== '') {
            try {
                $secret = Crypt::decryptString($rawSecret);
            } catch (Throwable) {
                $secret = $rawSecret;
            }
        }

        $endpoint = trim((string) $this->configurations->get('media_s3_endpoint', ''));
        $publicUrl = trim((string) $this->configurations->get('media_s3_url', ''));

        return Storage::build([
            'driver' => 's3',
            'key' => (string) $this->configurations->get('media_s3_key', config('filesystems.disks.s3.key', '')),
            'secret' => $secret !== '' ? $secret : (string) config('filesystems.disks.s3.secret', ''),
            'region' => (string) $this->configurations->get('media_s3_region', config('filesystems.disks.s3.region', 'auto')),
            'bucket' => (string) $this->configurations->get('media_s3_bucket', config('filesystems.disks.s3.bucket', '')),
            'endpoint' => $endpoint !== '' ? $endpoint : config('filesystems.disks.s3.endpoint'),
            'url' => $publicUrl !== '' ? $publicUrl : config('filesystems.disks.s3.url'),
            'use_path_style_endpoint' => $this->configurations->isEnabled('media_s3_use_path_style', false),
            'throw' => true,
        ]);
    }

    /**
     * Instantiate Intervention Image v4 preferring Imagick when available, falling back to GD.
     */
    protected function createImageManager(): ImageManager
    {
        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            return new ImageManager(new ImagickDriver);
        }

        return new ImageManager(new GdDriver);
    }

    /**
     * Generate a strictly lowercase Linux-safe filename stem.
     */
    protected function generateSafeFilename(string $prefix): string
    {
        $cleanPrefix = $this->sanitisePathSegment($prefix, 'media');

        return $cleanPrefix.'_'.time().'_'.Str::lower(Str::random(8));
    }

    /**
     * Sanitise a single lowercase path segment (blocking traversal and special characters).
     */
    protected function sanitisePathSegment(string $segment, string $fallback): string
    {
        $cleaned = strtolower((string) preg_replace('/[^a-zA-Z0-9_-]+/', '_', trim($segment)));
        $cleaned = trim($cleaned, '_-');

        return $cleaned !== '' ? $cleaned : $fallback;
    }

    /**
     * Sanitise a relative subdirectory path under public/images/.
     */
    protected function sanitiseDirectoryPath(string $directory): string
    {
        $segments = array_filter(
            explode('/', str_replace('\\', '/', trim($directory, '/\\ '))),
            static fn (string $part): bool => $part !== '' && $part !== '.' && $part !== '..'
        );

        $safeSegments = array_map(
            fn (string $part): string => $this->sanitisePathSegment($part, 'general'),
            $segments
        );

        return implode('/', $safeSegments);
    }
}
