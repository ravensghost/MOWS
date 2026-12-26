<?php

declare(strict_types=1);

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests for chronological date conversion helpers
 * (world_date() and real_date() across real_world, fractional, and offset engines).
 */
class ChronologicalEngineTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    protected function tearDown(): void
    {
        Cache::forget('chronology_active');
        parent::tearDown();
    }

    #[Test]
    public function world_date_returns_empty_string_when_input_is_null_or_empty(): void
    {
        $this->assertSame('', world_date(null));
        $this->assertSame('', world_date(''));
    }

    #[Test]
    public function real_date_returns_empty_string_when_input_is_null_or_empty(): void
    {
        $this->assertSame('', real_date(null));
        $this->assertSame('', real_date(''));
    }

    #[Test]
    public function world_date_uses_fallback_format_for_real_world_algorithm(): void
    {
        Cache::put('chronology_active', [
            'engine_title' => 'Standard Gregorian',
            'calculation_algorithm' => 'real_world',
        ], 3600);

        $date = Carbon::create(2026, 7, 15, 14, 30, 0);

        $this->assertSame('Jul 15, 2026 14:30', world_date($date));
        $this->assertSame('2026-07-15', world_date($date, 'Y-m-d'));
    }

    #[Test]
    public function world_date_calculates_fractional_chronology_with_prefix_and_suffix(): void
    {
        Cache::put('chronology_active', [
            'engine_title' => 'Fractional Epoch',
            'calculation_algorithm' => 'fractional',
            'date_prefix' => 'Epoch',
            'date_suffix' => ' FE',
            'base_earth_year' => 2026,
            'base_system_value' => 50000.0,
            'temporal_multiplier' => 1000.0,
        ], 3600);

        // 1 Jan 2026: dayOfYear = 1, daysInYear = 365 => 50000 + (1 / 365) * 1000 = 50002.7
        $date = Carbon::create(2026, 1, 1, 0, 0, 0);

        $this->assertSame('Epoch 50002.7 FE', world_date($date));
    }

    #[Test]
    public function world_date_calculates_offset_chronology_and_replaces_day_placeholder(): void
    {
        Cache::put('chronology_active', [
            'engine_title' => 'Imperial Offset',
            'calculation_algorithm' => 'offset',
            'date_prefix' => 'Year ',
            'date_suffix' => ' AE (Day {day})',
            'base_earth_year' => 2026,
            'base_system_value' => 10191,
            'temporal_multiplier' => 1,
        ], 3600);

        // 2027 - 2026 + 10191 = 10192; 10 Jan is day 10
        $date = Carbon::create(2027, 1, 10, 12, 0, 0);

        $this->assertSame('Year 10192 AE (Day 10)', world_date($date));
    }

    #[Test]
    public function real_date_converts_fractional_value_back_to_lore_era_gregorian_date(): void
    {
        Cache::put('chronology_active', [
            'engine_title' => 'Fractional Epoch',
            'calculation_algorithm' => 'fractional',
            'date_prefix' => 'Epoch',
            'date_suffix' => '',
            'base_earth_year' => 2000,
            'base_earth_modifier' => 300,
            'base_system_value' => 50000.0,
            'temporal_multiplier' => 1000.0,
        ], 3600);

        // Net = 2000.0 => +2 years from (2000 + 300) = 2302, day 1 (Jan 01, 2302)
        $this->assertSame('Jan 01, 2302', real_date('Epoch 52000.0'));
    }

    #[Test]
    public function real_date_converts_offset_value_back_to_gregorian_year(): void
    {
        Cache::put('chronology_active', [
            'engine_title' => 'Imperial Offset',
            'calculation_algorithm' => 'offset',
            'date_prefix' => 'Year ',
            'date_suffix' => ' AE',
            'base_earth_year' => 2026,
            'base_earth_modifier' => 0,
            'base_system_value' => 10191,
            'temporal_multiplier' => 1,
        ], 3600);

        // 2026 - 10191 + 10195 = 2030
        $this->assertSame('Jan 01, 2030', real_date('Year 10195 AE'));
    }
}
