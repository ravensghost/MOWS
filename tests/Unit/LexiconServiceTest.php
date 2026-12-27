<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\LexiconService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for App\Services\LexiconService covering singleton resolution,
 * installedLocales(), and gb fallback.
 */
class LexiconServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function lexicon_service_is_registered_as_singleton_and_resolves_gb_fallback(): void
    {
        $first = app(LexiconService::class);
        $second = app(LexiconService::class);

        $this->assertSame($first, $second);
        $this->assertContains('gb', $first->installedLocales());
        $this->assertSame('Batch 2 Fallback', lexicon('label_Test_BatchTwoSingleton', 'Batch 2 Fallback'));
    }
}
