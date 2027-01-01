<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\DemoModeRestrictedException;
use App\Exceptions\EditLockConflictException;
use App\Exceptions\OptimisticConcurrencyException;
use App\Exceptions\PackageSignatureException;
use App\Exceptions\UnsafeAssetException;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DomainExceptionsTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function domain_exceptions_render_canonical_four_key_json_envelope(): void
    {
        $request = Request::create('/api/v1/test', 'POST', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $now = Carbon::parse('2027-01-01T12:00:00Z');

        $cases = [
            [new EditLockConflictException('Locked', 7, 'Alice', $now), 423, ['locked' => true, 'locked_by_user_id' => 7, 'locked_by_name' => 'Alice', 'locked_at' => $now->toIso8601String()]],
            [new OptimisticConcurrencyException('Conflict', $now), 409, ['conflict' => true, 'current_updated_at' => $now->toIso8601String()]],
            [new DemoModeRestrictedException('Demo locked'), 403, ['demo_mode_restricted' => true]],
            [new PackageSignatureException('Bad sig', 'checksum_mismatch'), 422, ['reason' => 'checksum_mismatch']],
            [new UnsafeAssetException('Bad SVG', 'script_tag'), 422, ['reason' => 'script_tag']],
        ];

        foreach ($cases as [$exception, $expectedStatus, $expectedData]) {
            $response = $exception->render($request);

            $this->assertInstanceOf(JsonResponse::class, $response);
            $this->assertSame($expectedStatus, $response->getStatusCode());

            $json = $response->getData(true);
            $this->assertSame(['success', 'message', 'data', 'redirect'], array_keys($json));
            $this->assertFalse($json['success']);
            $this->assertSame($expectedData, $json['data']);
            $this->assertNull($json['redirect']);
        }
    }
}
