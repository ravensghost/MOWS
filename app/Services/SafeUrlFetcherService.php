<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use finfo;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Shared Blank Core SSRF-safe "Import Once" external URL fetcher.
 *
 * Reused by Core Module 8 (MediaStorageService) and Track 2 packages
 * (skin_studio, ai_core, social_studio) to safely fetch external raster images
 * or text/HTML resources with pre-connection DNS validation, redirect-hop
 * re-validation, strict byte caps, binary MIME verification, and Demo Mode lockout.
 */
class SafeUrlFetcherService
{
    public const MAX_REDIRECT_HOPS = 3;

    public const TIMEOUT_SECONDS = 5;

    public const MAX_TEXT_BYTES = 2097152; // 2 MB

    public const MAX_IMAGE_BYTES = 5242880; // 5 MB

    /**
     * Permitted binary MIME types for raster image imports.
     *
     * @var list<string>
     */
    public const ALLOWED_IMAGE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /**
     * Permitted binary MIME types for text/HTML imports.
     *
     * @var list<string>
     */
    public const ALLOWED_TEXT_MIMES = [
        'text/plain',
        'text/html',
        'text/markdown',
        'application/json',
        'application/xml',
        'text/xml',
    ];

    /**
     * Optional custom DNS resolver for deterministic unit testing.
     * Signature: fn(string $host): list<string>
     */
    public function __construct(
        protected ?Closure $dnsResolver = null
    ) {}

    /**
     * Fetch a raster image (JPEG, PNG, or WebP) up to 5 MB after full SSRF validation.
     *
     * @return array{
     *     body: string,
     *     mime: string,
     *     size: int,
     *     final_url: string
     * }
     *
     * @throws RuntimeException
     */
    public function fetchImage(string $url): array
    {
        return $this->fetch(
            url: $url,
            maxBytes: self::MAX_IMAGE_BYTES,
            allowedMimes: self::ALLOWED_IMAGE_MIMES,
            acceptHeader: 'image/webp,image/png,image/jpeg;q=0.9,*/*;q=0.1'
        );
    }

    /**
     * Fetch a text/HTML/JSON document up to 2 MB after full SSRF validation.
     *
     * @return array{
     *     body: string,
     *     mime: string,
     *     size: int,
     *     final_url: string
     * }
     *
     * @throws RuntimeException
     */
    public function fetchText(string $url): array
    {
        return $this->fetch(
            url: $url,
            maxBytes: self::MAX_TEXT_BYTES,
            allowedMimes: self::ALLOWED_TEXT_MIMES,
            acceptHeader: 'text/html,text/plain,application/json;q=0.9,*/*;q=0.1'
        );
    }

    /**
     * Validate a URL's scheme, host, and resolved DNS IP addresses against
     * SSRF blocklists (loopback, RFC 1918 private, link-local, and reserved ranges).
     *
     * @return array{
     *     url: string,
     *     scheme: string,
     *     host: string,
     *     ips: list<string>
     * }
     *
     * @throws RuntimeException
     */
    public function validateUrl(string $url): array
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            throw new RuntimeException('External URL cannot be empty.');
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            throw new RuntimeException('External URL is malformed.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Only http:// and https:// external URLs are permitted.');
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            throw new RuntimeException('External URL must contain a valid hostname.');
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            throw new RuntimeException('Loopback and local hostnames are blocked.');
        }

        $ips = $this->resolveHostIps($host);
        if ($ips === []) {
            throw new RuntimeException("Unable to resolve DNS records for host '{$host}'.");
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new RuntimeException("Blocked non-public IP address ({$ip}) resolved for host '{$host}'.");
            }
        }

        return [
            'url' => $trimmed,
            'scheme' => $scheme,
            'host' => $host,
            'ips' => $ips,
        ];
    }

    /**
     * Determine whether an IPv4 or IPv6 address is strictly publicly routable.
     */
    public function isPublicIp(string $ip): bool
    {
        $trimmed = trim($ip);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        // Unwrap IPv4-mapped IPv6 addresses (e.g. ::ffff:127.0.0.1) so they cannot bypass IPv4 checks
        if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $trimmed, $matches) === 1) {
            $trimmed = $matches[1];
        }

        // PHP's FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE blocks:
        // IPv4: 0.0.0.0/8, 10.0.0.0/8, 127.0.0.0/8, 169.254.0.0/16, 172.16.0.0/12, 192.168.0.0/16, etc.
        // IPv6: ::1, fc00::/7, fe80::/10, etc.
        return filter_var(
            $trimmed,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /**
     * Core SSRF-hardened fetch loop with manual redirect re-validation,
     * hard byte caps, and binary finfo MIME verification.
     *
     * @param  list<string>  $allowedMimes
     * @return array{
     *     body: string,
     *     mime: string,
     *     size: int,
     *     final_url: string
     * }
     *
     * @throws RuntimeException
     */
    protected function fetch(
        string $url,
        int $maxBytes,
        array $allowedMimes,
        string $acceptHeader
    ): array {
        if ($this->isDemoMode()) {
            throw new RuntimeException('External URL fetching is unconditionally disabled in Demo Mode.');
        }

        $currentUrl = trim($url);

        for ($hop = 0; $hop <= self::MAX_REDIRECT_HOPS; $hop++) {
            $this->validateUrl($currentUrl);

            $response = Http::withoutRedirecting()
                ->timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'Accept' => $acceptHeader,
                    'User-Agent' => 'MOWS-MediaFetcher/1.0',
                ])
                ->get($currentUrl);

            $status = $response->status();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                if ($hop >= self::MAX_REDIRECT_HOPS) {
                    throw new RuntimeException('External URL exceeded maximum allowed redirect hops ('.self::MAX_REDIRECT_HOPS.').');
                }

                $location = trim((string) $response->header('Location'));
                if ($location === '') {
                    throw new RuntimeException('Redirect response is missing a Location header.');
                }

                $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);

                continue;
            }

            if (! $response->successful()) {
                throw new RuntimeException("External URL returned HTTP status {$status}.");
            }

            $contentLengthHeader = $response->header('Content-Length');
            if ($contentLengthHeader !== '' && is_numeric($contentLengthHeader) && (int) $contentLengthHeader > $maxBytes) {
                throw new RuntimeException("External payload exceeds maximum allowed size ({$maxBytes} bytes).");
            }

            $body = $response->body();
            $size = strlen($body);

            if ($size === 0) {
                throw new RuntimeException('External URL returned an empty response body.');
            }

            if ($size > $maxBytes) {
                throw new RuntimeException("External payload exceeds maximum allowed size ({$maxBytes} bytes).");
            }

            $detectedMime = $this->detectBinaryMime($body);
            if (! in_array($detectedMime, $allowedMimes, true)) {
                throw new RuntimeException(
                    "External payload MIME type '{$detectedMime}' is not permitted."
                );
            }

            return [
                'body' => $body,
                'mime' => $detectedMime,
                'size' => $size,
                'final_url' => $currentUrl,
            ];
        }

        throw new RuntimeException('External URL exceeded maximum allowed redirect hops.');
    }

    /**
     * Resolve all IPv4 and IPv6 addresses for a hostname (or return literal IPs directly).
     *
     * @return list<string>
     */
    protected function resolveHostIps(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        if ($this->dnsResolver !== null) {
            $resolved = ($this->dnsResolver)($host);

            return is_array($resolved)
                ? array_values(array_filter(array_map('strval', $resolved), static fn (string $ip): bool => $ip !== ''))
                : [];
        }

        $ips = [];

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (! empty($record['ip'])) {
                        $ips[] = (string) $record['ip'];
                    }
                    if (! empty($record['ipv6'])) {
                        $ips[] = (string) $record['ipv6'];
                    }
                }
            }
        }

        if ($ips === []) {
            $ipv4s = @gethostbynamel($host);
            if (is_array($ipv4s)) {
                foreach ($ipv4s as $ipv4) {
                    $ips[] = (string) $ipv4;
                }
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Detect the true binary MIME type from raw response bytes using PHP's finfo extension.
     */
    protected function detectBinaryMime(string $bytes): string
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->buffer($bytes);

        return is_string($detected) ? strtolower(trim($detected)) : 'application/octet-stream';
    }

    /**
     * Resolve a relative or absolute redirect Location header against the current URL.
     */
    protected function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        $base = parse_url($baseUrl);
        if (! is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return $location;
        }

        $scheme = $base['scheme'];
        $host = $base['host'];
        $port = isset($base['port']) ? ':'.$base['port'] : '';

        if (str_starts_with($location, '//')) {
            return $scheme.':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return "{$scheme}://{$host}{$port}{$location}";
        }

        $basePath = (string) ($base['path'] ?? '/');
        $dir = rtrim(dirname($basePath), '/');

        return "{$scheme}://{$host}{$port}{$dir}/{$location}";
    }

    /**
     * Determine whether Demo Mode is currently active.
     */
    protected function isDemoMode(): bool
    {
        return filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN);
    }
}
