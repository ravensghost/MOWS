<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Ed25519EnvelopeService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests for App\Services\Ed25519EnvelopeService covering
 * detached Ed25519 signatures, subject_hash binding, and 72-hour offline grace windows.
 */
class Ed25519EnvelopeServiceTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    private Ed25519EnvelopeService $service;

    private string $secretKey;

    private string $publicKeyBase64;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new Ed25519EnvelopeService;
        $keypair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($keypair);
        $this->publicKeyBase64 = base64_encode(sodium_crypto_sign_publickey($keypair));

        config(['app.master_public_key' => $this->publicKeyBase64]);
    }

    #[Test]
    public function verify_detached_accepts_valid_signature_and_rejects_tampered_message(): void
    {
        $message = '{"pack_slug":"story_library","version":"2.0.0"}';
        $signature = base64_encode(sodium_crypto_sign_detached($message, $this->secretKey));

        $this->assertTrue($this->service->verifyDetached($message, $signature));
        $this->assertFalse($this->service->verifyDetached($message.' ', $signature));
        $this->assertFalse($this->service->verifyDetached($message, 'invalid-base64!'));
    }

    #[Test]
    public function verify_envelope_enforces_subject_hash_binding_and_canonical_ordering(): void
    {
        $now = 1_800_000_000;
        $payload = [
            'tier' => 'webmaster_5',
            'subject_hash' => $this->service->subjectHash('https://mows.download'),
            'issued_at' => $now - 3600,
            'expires_at' => $now + 86400,
        ];

        $canonical = $this->service->canonicalisePayload($payload);
        $signature = base64_encode(sodium_crypto_sign_detached($canonical, $this->secretKey));

        // Reversed key order in envelope payload must still verify identically
        $envelope = [
            'payload' => array_reverse($payload, true),
            'signature' => $signature,
        ];

        $validResult = $this->service->verifyEnvelope($envelope, 'https://MOWS.download', null, $now);
        $this->assertTrue($validResult['valid']);
        $this->assertFalse($validResult['in_grace_window']);
        $this->assertFalse($validResult['needs_refresh']);
        $this->assertSame('valid', $validResult['reason']);

        $mismatchResult = $this->service->verifyEnvelope($envelope, 'https://other-site.test', null, $now);
        $this->assertFalse($mismatchResult['valid']);
        $this->assertSame('subject_mismatch', $mismatchResult['reason']);
    }

    #[Test]
    public function verify_envelope_honours_72_hour_offline_grace_window_and_rejects_past_grace(): void
    {
        $now = 1_800_000_000;
        $payload = [
            'subject_hash' => $this->service->subjectHash('site-a'),
            'issued_at' => $now - 200_000,
            'expires_at' => $now - 3600, // Expired 1 hour ago (inside 72-hour grace window)
        ];

        $signature = base64_encode(
            sodium_crypto_sign_detached($this->service->canonicalisePayload($payload), $this->secretKey)
        );
        $envelope = ['payload' => $payload, 'signature' => $signature];

        $graceResult = $this->service->verifyEnvelope($envelope, 'site-a', null, $now);
        $this->assertTrue($graceResult['valid']);
        $this->assertTrue($graceResult['in_grace_window']);
        $this->assertTrue($graceResult['needs_refresh']);
        $this->assertSame('valid_grace_window', $graceResult['reason']);

        // Advance time beyond the 72-hour grace window
        $expiredResult = $this->service->verifyEnvelope(
            $envelope,
            'site-a',
            null,
            $now + Ed25519EnvelopeService::OFFLINE_GRACE_SECONDS
        );
        $this->assertFalse($expiredResult['valid']);
        $this->assertSame('expired', $expiredResult['reason']);
    }
}
