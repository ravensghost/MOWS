<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Middleware\VerifySignedPayload;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Zero-database unit tests for App\Http\Middleware\VerifySignedPayload covering
 * valid HMAC-SHA256 signatures, invalid signatures, and expired replay timestamps.
 */
class VerifySignedPayloadMiddlewareTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    private VerifySignedPayload $middleware;

    private string $secret = 'test-federation-shared-secret-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new VerifySignedPayload;
        config(['app.key' => $this->secret]);
    }

    #[Test]
    public function valid_hmac_signature_and_fresh_timestamp_passes_through(): void
    {
        $timestamp = now()->timestamp;
        $body = '{"event":"pulse_ack","site":"mows.download"}';
        $signature = VerifySignedPayload::computeSignature($timestamp, $body, $this->secret);

        $request = Request::create('/api/engine/pulse-ack', 'POST', [], [], [], [
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_SIGNATURE' => $signature,
        ], $body);

        $response = $this->middleware->handle($request, static fn (): Response => response()->json(['status' => 'success'], 200));

        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function invalid_signature_is_rejected_with_canonical_401_json(): void
    {
        $timestamp = now()->timestamp;
        $body = '{"event":"pulse_ack"}';

        $request = Request::create('/api/engine/pulse-ack', 'POST', [], [], [], [
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_SIGNATURE' => str_repeat('a', 64),
        ], $body);

        $response = $this->middleware->handle($request, static fn (): Response => response()->json(['status' => 'success'], 200));

        $this->assertSame(401, $response->getStatusCode());
        $payload = json_decode((string) $response->getContent(), true);
        $this->assertSame('error', $payload['status']);
        $this->assertArrayHasKey('message', $payload);
        $this->assertArrayHasKey('data', $payload);
        $this->assertArrayHasKey('redirect', $payload);
    }

    #[Test]
    public function expired_replay_timestamp_is_rejected_with_401(): void
    {
        $expiredTimestamp = now()->timestamp - (VerifySignedPayload::REPLAY_WINDOW_SECONDS + 60);
        $body = '{"event":"pulse_ack"}';
        $signature = VerifySignedPayload::computeSignature($expiredTimestamp, $body, $this->secret);

        $request = Request::create('/api/engine/pulse-ack', 'POST', [], [], [], [
            'HTTP_X_TIMESTAMP' => (string) $expiredTimestamp,
            'HTTP_X_SIGNATURE' => $signature,
        ], $body);

        $response = $this->middleware->handle($request, static fn (): Response => response()->json(['status' => 'success'], 200));

        $this->assertSame(401, $response->getStatusCode());
        $payload = json_decode((string) $response->getContent(), true);
        $this->assertStringContainsString('replay window', (string) $payload['message']);
    }
}
