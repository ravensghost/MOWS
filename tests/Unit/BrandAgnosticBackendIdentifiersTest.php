<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ErrorDiagnosticsService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests verifying brand-agnostic Core backend configuration flags
 * and technical cookie/identifier constants.
 */
class BrandAgnosticBackendIdentifiersTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function app_config_exposes_brand_agnostic_security_and_packaging_flags(): void
    {
        $appConfig = config('app');

        $this->assertIsArray($appConfig);
        $this->assertArrayHasKey('demo_mode', $appConfig);
        $this->assertArrayHasKey('allow_unsigned_zips', $appConfig);
        $this->assertArrayHasKey('master_public_key', $appConfig);
        $this->assertArrayHasKey('trusted_proxies', $appConfig);

        $this->assertIsBool($appConfig['demo_mode']);
        $this->assertIsBool($appConfig['allow_unsigned_zips']);
        $this->assertIsString($appConfig['master_public_key']);
    }

    #[Test]
    public function diagnostics_cookie_name_is_brand_agnostic(): void
    {
        $this->assertSame('admin_diag', ErrorDiagnosticsService::COOKIE_NAME);
    }
}
