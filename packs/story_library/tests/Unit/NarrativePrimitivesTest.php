<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for Blank Core narrative primitives:
 * format_reading_time() and dictation-enabled <x-metadata type="textarea">.
 */
class NarrativePrimitivesTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function format_reading_time_handles_zero_short_and_long_word_counts(): void
    {
        $this->assertSame('< 1 min read', format_reading_time(0));
        $this->assertSame('< 1 min read', format_reading_time(-10));
        $this->assertSame('1 min read', format_reading_time(150));
        $this->assertSame('1 min read', format_reading_time(200));
        $this->assertSame('3 min read', format_reading_time(450));
        $this->assertSame('5 min read', format_reading_time(1000, 200));
    }

    #[Test]
    public function textarea_component_renders_dictation_trigger_only_when_enabled(): void
    {
        $plain = Blade::render('<x-metadata type="textarea" name="notes" />');
        $this->assertStringNotContainsString('VoiceDictation', $plain);

        $withDictation = Blade::render('<x-metadata type="textarea" name="notes" :dictation="true" />');
        $this->assertStringContainsString('VoiceDictation', $withDictation);
        $this->assertStringContainsString('x-ref="dictationTarget"', $withDictation);
    }
}
