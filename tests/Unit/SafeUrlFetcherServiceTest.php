<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SafeUrlFetcherService;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Zero-database unit tests for App\Services\SafeUrlFetcherService covering
 * SSRF IPv4/IPv6 blocking, redirect-hop re-validation, byte caps, binary MIME
 * verification, and unconditional APP_DEMO_MODE=true disablement.
 */
class SafeUrlFetcherServiceTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo_mode' => false]);
    }

    /**
     * Create a valid 1x1 PNG binary payload for MIME and fetch tests.
     */
    private function tinyPngBytes(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            true
        );
    }

    #[Test]
    public function blocks_non_http_schemes_and_private_or_loopback_ipv4_and_ipv6_addresses(): void
    {
        $fetcher = new SafeUrlFetcherService(static fn (string $host): array => match ($host) {
            'internal.example.test' => ['10.0.0.5'],
            'metadata.example.test' => ['169.254.169.254'],
            'v6loopback.example.test' => ['::1'],
            'v6ula.example.test' => ['fd12:3456:789a::1'],
            'v4mapped.example.test' => ['::ffff:127.0.0.1'],
            default => ['93.184.216.34'],
        });

        $blockedUrls = [
            'file:///etc/passwd',
            'ftp://example.com/image.png',
            'http://localhost/secret.png',
            'http://127.0.0.1/secret.png',
            'http://192.168.1.10/secret.png',
            'http://172.16.0.4/secret.png',
            'https://internal.example.test/image.png',
            'https://metadata.example.test/latest/meta-data/',
            'https://v6loopback.example.test/image.png',
            'https://v6ula.example.test/image.png',
            'https://v4mapped.example.test/image.png',
        ];

        foreach ($blockedUrls as $url) {
            try {
                $fetcher->validateUrl($url);
                $this->fail("Expected SSRF URL to be blocked: {$url}");
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        }

        $validated = $fetcher->validateUrl('https://public.example.test/banner.png');
        $this->assertSame(['93.184.216.34'], $validated['ips']);
    }

    #[Test]
    public function fetches_valid_image_across_safe_redirects_and_verifies_binary_mime(): void
    {
        $pngBytes = $this->tinyPngBytes();

        Http::fake([
            'https://cdn.example.test/start' => Http::response('', 302, [
                'Location' => 'https://assets.example.test/final.png',
            ]),
            'https://assets.example.test/final.png' => Http::response($pngBytes, 200, [
                'Content-Type' => 'image/png',
            ]),
        ]);

        $fetcher = new SafeUrlFetcherService(static fn (): array => ['93.184.216.34']);

        $result = $fetcher->fetchImage('https://cdn.example.test/start');

        $this->assertSame('image/png', $result['mime']);
        $this->assertSame(strlen($pngBytes), $result['size']);
        $this->assertSame('https://assets.example.test/final.png', $result['final_url']);
    }

    #[Test]
    public function blocks_redirect_bouncing_from_public_host_to_loopback_or_private_ip(): void
    {
        Http::fake([
            'https://public.example.test/bounce' => Http::response('', 302, [
                'Location' => 'http://127.0.0.1/admin',
            ]),
        ]);

        $fetcher = new SafeUrlFetcherService(static fn (): array => ['93.184.216.34']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Blocked non-public IP address');

        $fetcher->fetchImage('https://public.example.test/bounce');
    }

    #[Test]
    public function rejects_exceeding_max_redirect_hops_oversize_payloads_and_spoofed_mimes(): void
    {
        $fetcher = new SafeUrlFetcherService(static fn (): array => ['93.184.216.34']);

        // 1. Too many redirect hops (4 hops > 3 max)
        Http::fake([
            'https://hop.example.test/1' => Http::response('', 302, ['Location' => 'https://hop.example.test/2']),
            'https://hop.example.test/2' => Http::response('', 302, ['Location' => 'https://hop.example.test/3']),
            'https://hop.example.test/3' => Http::response('', 302, ['Location' => 'https://hop.example.test/4']),
            'https://hop.example.test/4' => Http::response('', 302, ['Location' => 'https://hop.example.test/5']),
        ]);

        try {
            $fetcher->fetchImage('https://hop.example.test/1');
            $this->fail('Expected redirect hop ceiling to reject.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('maximum allowed redirect hops', $e->getMessage());
        }

        // 2. Spoofed MIME (plain text masquerading as .png)
        Http::fake([
            'https://spoof.example.test/fake.png' => Http::response('<html>not an image</html>', 200, [
                'Content-Type' => 'image/png',
            ]),
        ]);

        try {
            $fetcher->fetchImage('https://spoof.example.test/fake.png');
            $this->fail('Expected binary MIME mismatch to reject.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not permitted', $e->getMessage());
        }

        // 3. Oversize payload rejected via Content-Length header
        Http::fake([
            'https://big.example.test/huge.png' => Http::response($this->tinyPngBytes(), 200, [
                'Content-Length' => (string) (SafeUrlFetcherService::MAX_IMAGE_BYTES + 1),
            ]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('exceeds maximum allowed size');

        $fetcher->fetchImage('https://big.example.test/huge.png');
    }

    #[Test]
    public function unconditionally_disabled_when_demo_mode_is_active(): void
    {
        config(['app.demo_mode' => true]);

        $fetcher = new SafeUrlFetcherService(static fn (): array => ['93.184.216.34']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('disabled in Demo Mode');

        $fetcher->fetchImage('https://public.example.test/image.png');
    }
}
