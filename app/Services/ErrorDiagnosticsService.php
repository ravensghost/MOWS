<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Configuration;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;
use Throwable;
use Illuminate\Support\Facades\File;

/**
 * Manages unique Error Reference IDs (ERR-YYYYMMDD-XXXX), zero-DB HMAC-SHA256
 * signed `admin_diag` cookies for 500/503 diagnostic traces, secret redaction,
 * and cache-deduplicated critical error alerts.
 */
class ErrorDiagnosticsService
{
    public const COOKIE_NAME = 'admin_diag';

    public const COOKIE_TTL_MINUTES = 720; // 12 hours

    public const ALERT_DEDUPE_SECONDS = 900; // 15 minutes

    public const PRUNE_CACHE_KEY = 'diagnostics_error_log_pruned';

    public const MAX_LOG_BYTES = 5242880; // 5 MB shared-hosting safety cap

    public const MAX_TAIL_READ_BYTES = 524288; // 512 KB in-memory parse cap

    public const LOG_RETENTION_DAYS = 14;
    /**
     * Generate a unique, human-readable Error Reference ID (ERR-YYYYMMDD-XXXX).
     */
    public function generateErrorId(): string
    {
        return sprintf(
            'ERR-%s-%s',
            now()->format('Ymd'),
            strtoupper(Str::random(4))
        );
    }

    /**
     * Determine whether Demo Mode is active (admin diagnostic traces are always disabled in Demo Mode).
     */
    public function isDemoMode(): bool
    {
        $configured = config('app.demo_mode');

        if ($configured !== null) {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('APP_DEMO_MODE', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Determine whether a user holds administrative clearance eligible for diagnostic traces.
     */
    public function isUserEligibleForDiagnostics(?User $user, ?Request $request = null): bool
    {
        if (! $user instanceof User || $this->isDemoMode()) {
            return false;
        }

        if ($user->role === 'webmaster' || $user->hasRole('webmaster')) {
            return true;
        }

        if (app(EmergencyAccessService::class)->hasActiveSession($request, $user)) {
            return true;
        }

        return $user->can('access_admin') || $user->can('view_audit_logs');
    }

    /**
     * Queue a signed HttpOnly `admin_diag` cookie for an eligible administrator,
     * or clear it if the user is not eligible (or Demo Mode is active).
     */
    public function syncCookieForUser(?User $user, ?Request $request = null): void
    {
        if (! $this->isUserEligibleForDiagnostics($user, $request)) {
            $this->clearCookie();

            return;
        }

        $cookie = $this->makeSignedCookie((int) $user->id, $request);
        if ($cookie !== null) {
            Cookie::queue($cookie);
        }
    }

    /**
     * Queue cookie expiration so `admin_diag` is removed from the browser.
     */
    public function clearCookie(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE_NAME, '/'));
    }

    /**
     * Build an HMAC-SHA256 signed `admin_diag` cookie payload: base64url(userId|expiresAt).hmac
     */
    public function makeSignedCookie(int $userId, ?Request $request = null): ?SymfonyCookie
    {
        $signingKey = $this->resolveSigningKey();
        if ($signingKey === '') {
            return null;
        }

        $expiresAt = now()->addMinutes(self::COOKIE_TTL_MINUTES)->timestamp;
        $payload = rtrim(strtr(base64_encode("{$userId}|{$expiresAt}"), '+/', '-_'), '=');
        $signature = hash_hmac('sha256', $payload, $signingKey);
        $token = "{$payload}.{$signature}";

        $isSecure = (bool) config('session.secure', false)
            || ($request !== null && $request->isSecure());

        return cookie(
            name: self::COOKIE_NAME,
            value: $token,
            minutes: self::COOKIE_TTL_MINUTES,
            path: '/',
            domain: config('session.domain'),
            secure: $isSecure,
            httpOnly: true,
            raw: false,
            sameSite: 'lax'
        );
    }

    /**
     * Verify the `admin_diag` cookie purely in PHP with zero database or session queries.
     */
    public function hasValidAdminDiagCookie(?Request $request = null): bool
    {
        if ($this->isDemoMode()) {
            return false;
        }

        $rawToken = $request?->cookies->get(self::COOKIE_NAME)
            ?? ($_COOKIE[self::COOKIE_NAME] ?? null);

        if (! is_string($rawToken) || ! str_contains($rawToken, '.')) {
            return false;
        }

        [$payload, $providedSignature] = explode('.', $rawToken, 2);
        if ($payload === '' || $providedSignature === '') {
            return false;
        }

        $signingKey = $this->resolveSigningKey();
        if ($signingKey === '') {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $payload, $signingKey);
        if (! hash_equals($expectedSignature, $providedSignature)) {
            return false;
        }

        $padded = strtr($payload, '-_', '+/') . str_repeat('=', (4 - strlen($payload) % 4) % 4);
        $decoded = base64_decode($padded, true);
        if (! is_string($decoded) || ! str_contains($decoded, '|')) {
            return false;
        }

        [$userIdRaw, $expiresAtRaw] = explode('|', $decoded, 2);

        return ctype_digit($userIdRaw)
            && (int) $userIdRaw > 0
            && ctype_digit($expiresAtRaw)
            && (int) $expiresAtRaw > time();
    }

    /**
     * Record a server exception with its Error Reference ID and return a secret-redacted diagnostic payload.
     *
     * @return array<string, mixed>
     */
    public function captureException(Throwable $exception, Request $request, int $statusCode = 500): array
    {
        $errorId = $this->generateErrorId();

        $redactedMessage = $this->redactSecrets($exception->getMessage());
        $redactedTrace = $this->redactSecrets(mb_substr($exception->getTraceAsString(), 0, 6000));
        $relativeFile = $this->stripBasePath($exception->getFile());

        $diagnostic = [
            'error_id' => $errorId,
            'status' => $statusCode,
            'exception' => $exception::class,
            'message' => $redactedMessage !== '' ? $redactedMessage : 'Unhandled server exception.',
            'file' => $relativeFile,
            'line' => $exception->getLine(),
            'method' => $request->getMethod(),
            'path' => '/' . ltrim($request->path(), '/'),
            'timestamp' => now()->toIso8601String(),
            'trace' => $redactedTrace,
        ];

        try {
            Log::error("[{$errorId}] HTTP {$statusCode} {$diagnostic['exception']}: {$diagnostic['message']}", [
                'error_id' => $errorId,
                'status' => $statusCode,
                'file' => $relativeFile,
                'line' => $exception->getLine(),
                'method' => $diagnostic['method'],
                'path' => $diagnostic['path'],
                'ip' => $request->ip(),
            ]);
        } catch (Throwable) {
            // Never allow logging failures to break error rendering
        }

        if ($statusCode >= 500) {
            $this->dispatchDeduplicatedCriticalAlert($diagnostic);
        }

        return $diagnostic;
    }

    /**
     * Strip passwords, API keys, Bearer tokens, cookies, and .env secrets from diagnostic strings.
     */
    public function redactSecrets(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $patterns = [
            // Key-value secret assignments (password=..., api_key: ..., token=..., secret=...)
            '/((?:password|passwd|pwd|secret|token|api[_-]?key|access[_-]?key|private[_-]?key|db_password|mail_password|app_key)\s*[=:]\s*)([^\s,"\';&]+)/i' => '$1[REDACTED]',
            // Bearer / Basic authorisation headers
            '/(Authorization\s*:\s*(?:Bearer|Basic)\s+)([^\s,"\']+)/i' => '$1[REDACTED]',
            // Common provider key prefixes (OpenAI/Anthropic/GitHub/AWS/Discord webhooks)
            '/\b(?:sk-[A-Za-z0-9_-]{12,}|ghp_[A-Za-z0-9]{20,}|AKIA[0-9A-Z]{16})\b/' => '[REDACTED_KEY]',
            '#https://discord(?:app)?\.com/api/webhooks/\d+/[A-Za-z0-9_-]+#i' => '[REDACTED_WEBHOOK]',
            // DSN credentials (mysql://user:pass@host)
            '#([a-z0-9+.-]+://[^:/\s]+:)([^@\s]+)(@)#i' => '$1[REDACTED]$3',
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $text);
    }

    /**
     * Send optional cache-deduplicated Discord/email critical error alerts when enabled in Global Configurations.
     *
     * @param array<string, mixed> $diagnostic
     */
    protected function dispatchDeduplicatedCriticalAlert(array $diagnostic): void
    {
        if ($this->isDemoMode()) {
            return;
        }

        try {
            $enabledRaw = Configuration::where('configuration_token', 'critical_error_alerts_enabled')
                ->value('configuration_payload');

            if (! in_array(strtolower(trim((string) $enabledRaw)), ['1', 'true', 'yes', 'enabled', 'on'], true)) {
                return;
            }

            $fingerprint = sha1(
                ($diagnostic['exception'] ?? '') . '|' . ($diagnostic['file'] ?? '') . '|' . ($diagnostic['line'] ?? 0)
            );
            $cacheKey = 'diagnostics_alert_dedupe_' . $fingerprint;

            if (! Cache::add($cacheKey, true, self::ALERT_DEDUPE_SECONDS)) {
                return;
            }

            $summary = sprintf(
                '[%s] HTTP %d (%s) at %s:%d on %s %s — %s',
                $diagnostic['error_id'],
                (int) $diagnostic['status'],
                $diagnostic['exception'],
                $diagnostic['file'],
                (int) $diagnostic['line'],
                $diagnostic['method'],
                $diagnostic['path'],
                mb_substr((string) $diagnostic['message'], 0, 220)
            );

            MultiChannelNotificationService::sendDiscord('alerts', "**[CRITICAL ERROR]** {$summary}");

            $webmasterEmail = User::whereHas('roles', fn ($q) => $q->where('name', 'webmaster'))
                ->value('email');

            if (! empty($webmasterEmail)) {
                MultiChannelNotificationService::sendEmail(
                    (string) $webmasterEmail,
                    "Critical Error Alert ({$diagnostic['error_id']})",
                    'emails.notification',
                    [
                        'title' => "Critical Server Error ({$diagnostic['error_id']})",
                        'body' => $summary,
                        'url' => url('/admin/error-logs'),
                    ]
                );
            }
        } catch (Throwable) {
            // Never allow alert dispatch failures to cascade during a 500 error
        }
    }

    /**
     * Resolve the raw HMAC signing key from `app.key` without touching the database.
     */
    protected function resolveSigningKey(): string
    {
        $key = (string) config('app.key', '');

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            return is_string($decoded) ? $decoded : '';
        }

        return $key;
    }

    /**
     * Convert an absolute server file path into a clean project-relative path.
     */
    protected function stripBasePath(string $path): string
    {
        $normalisedPath = str_replace('\\', '/', $path);
        $normalisedBase = rtrim(str_replace('\\', '/', base_path()), '/') . '/';

        if (str_starts_with($normalisedPath, $normalisedBase)) {
            return substr($normalisedPath, strlen($normalisedBase));
        }

        return $normalisedPath;
    }
    /**
     * Read and parse recent entries from `storage/logs/laravel.log` safely within shared-hosting
     * memory limits, applying secret redaction and optional Error ID / severity filters.
     *
     * @return array<int, array<string, mixed>>
     */
    public function readRecentEntries(
        ?string $errorIdFilter = null,
        ?string $levelFilter = null,
        int $limit = 100,
        ?string $logPath = null
    ): array {
        $path = $logPath ?? storage_path('logs/laravel.log');

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $fileSize = (int) filesize($path);
        if ($fileSize <= 0) {
            return [];
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        try {
            $offset = max(0, $fileSize - self::MAX_TAIL_READ_BYTES);
            if ($offset > 0) {
                fseek($handle, $offset);
                // Discard partial first line when seeking mid-file
                fgets($handle);
            }

            $rawTail = (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        $pattern = '/^\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\]\s+([a-zA-Z0-9_-]+)\.([A-Z]+):\s+(.*)$/m';
        $matches = [];
        preg_match_all($pattern, $rawTail, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        if (empty($matches)) {
            return [];
        }

        $normalisedErrorId = strtoupper(trim((string) $errorIdFilter));
        $normalisedLevel = strtoupper(trim((string) $levelFilter));
        $entries = [];
        $totalMatches = count($matches);

        for ($i = $totalMatches - 1; $i >= 0; $i--) {
            $match = $matches[$i];
            $timestamp = (string) $match[1][0];
            $environment = (string) $match[2][0];
            $level = strtoupper((string) $match[3][0]);
            $headline = trim((string) $match[4][0]);

            $startPos = (int) $match[0][1];
            $nextPos = ($i + 1 < $totalMatches) ? (int) $matches[$i + 1][0][1] : strlen($rawTail);
            $rawBlock = trim(substr($rawTail, $startPos, $nextPos - $startPos));

            $errorId = null;
            if (preg_match('/\b(ERR-\d{8}-[A-Z0-9]{4})\b/i', $rawBlock, $idMatch)) {
                $errorId = strtoupper($idMatch[1]);
            }

            if ($normalisedLevel !== '' && $normalisedLevel !== 'ALL' && $level !== $normalisedLevel) {
                continue;
            }

            if ($normalisedErrorId !== '') {
                $haystack = strtoupper(($errorId ?? '') . ' ' . $headline);
                if (! str_contains($haystack, $normalisedErrorId)) {
                    continue;
                }
            }

            $redactedHeadline = $this->redactSecrets(mb_substr($headline, 0, 400));
            $redactedSnippet = $this->redactSecrets(mb_substr($rawBlock, 0, 1500));

            $entries[] = [
                'timestamp' => $timestamp,
                'environment' => $environment,
                'level' => $level,
                'error_id' => $errorId,
                'message' => $redactedHeadline,
                'copy_payload' => sprintf(
                    "[%s] %s%s — %s",
                    $timestamp,
                    $errorId ? "{$errorId} " : '',
                    $level,
                    $redactedSnippet
                ),
            ];

            if (count($entries) >= $limit) {
                break;
            }
        }

        return $entries;
    }

    /**
     * Rotate oversized `laravel.log` files and prune rotated logs older than 14 days.
     * Cache-gated to run at most once every 24 hours when invoked lazily on shared hosting.
     */
    public function maybeRotateAndPruneLogs(?string $logDir = null, bool $force = false): bool
    {
        if (! $force && Cache::has(self::PRUNE_CACHE_KEY)) {
            return false;
        }

        $directory = $logDir ?? storage_path('logs');
        if (! is_dir($directory)) {
            return false;
        }

        $rotatedOrPruned = false;
        $activeLog = $directory . DIRECTORY_SEPARATOR . 'laravel.log';

        if (is_file($activeLog) && filesize($activeLog) > self::MAX_LOG_BYTES) {
            $archivePath = $directory . DIRECTORY_SEPARATOR . 'laravel-' . now()->format('Y-m-d-His') . '.log';
            if (@rename($activeLog, $archivePath)) {
                @file_put_contents($activeLog, '');
                $rotatedOrPruned = true;
            }
        }

        $cutoffTimestamp = now()->subDays(self::LOG_RETENTION_DAYS)->timestamp;
        foreach (File::glob($directory . DIRECTORY_SEPARATOR . 'laravel-*.log') ?: [] as $rotatedFile) {
            if (is_file($rotatedFile) && (int) filemtime($rotatedFile) < $cutoffTimestamp) {
                @unlink($rotatedFile);
                $rotatedOrPruned = true;
            }
        }

        Cache::put(self::PRUNE_CACHE_KEY, now()->toIso8601String(), 86400);

        return $rotatedOrPruned;
    }
}