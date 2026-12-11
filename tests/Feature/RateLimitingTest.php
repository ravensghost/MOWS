<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('auth-login');
        RateLimiter::clear('auth-register-reset');
        RateLimiter::clear('public-submissions');
        RateLimiter::clear('api-public');
        RateLimiter::clear('api-inbound');
    }

    public function test_login_attempts_are_throttled_after_five_failed_requests(): void
    {
        $payload = [
            'email' => 'throttled@mows.engine',
            'password' => 'wrongpassword',
        ];

        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/login', $payload);
            // Failed credentials return 422 or redirect, not 429 yet
            $this->assertNotSame(429, $response->getStatusCode());
        }

        // 6th attempt must be throttled with 429 Too Many Requests
        $response = $this->postJson('/login', $payload);
        $response->assertStatus(429);
        $response->assertJson([
            'status' => 'error',
            'redirect' => null,
        ]);
        $this->assertArrayHasKey('retry_after', $response->json('data'));
    }

    public function test_registration_attempts_are_throttled_after_five_requests(): void
    {
        $payload = [
            'name' => 'Throttle Test',
            'email' => 'reg_throttle@mows.engine',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];

        for ($i = 0; $i < 5; $i++) {
            $response = $this->post('/register', $payload);
            $this->assertNotSame(429, $response->getStatusCode());
        }

        // 6th attempt must be throttled
        $response = $this->postJson('/register', $payload);
        $response->assertStatus(429);
        $response->assertJson([
            'status' => 'error',
        ]);
    }

    public function test_public_submissions_are_throttled_after_ten_requests(): void
    {
        $payload = [
            'name' => 'Candidate',
            'email' => 'candidate@mows.engine',
            'persona_name' => 'Cadet Throttle',
            'sample_post' => 'Sample authoring text for candidate petition.',
        ];

        for ($i = 0; $i < 10; $i++) {
            $response = $this->postJson('/form/application', $payload);
            $this->assertNotSame(429, $response->getStatusCode());
        }

        // 11th attempt must be throttled
        $response = $this->postJson('/form/application', $payload);
        $response->assertStatus(429);
        $response->assertJson([
            'status' => 'error',
        ]);
    }

    public function test_public_api_endpoints_are_rate_limited(): void
    {
        $response = $this->getJson('/api/engine/version');
        $response->assertOk();
        $this->assertTrue($response->headers->has('X-RateLimit-Limit'));
        $this->assertSame('60', (string) $response->headers->get('X-RateLimit-Limit'));
    }
}
