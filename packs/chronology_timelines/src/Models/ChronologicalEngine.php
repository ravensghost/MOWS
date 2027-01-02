<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Defines a configurable in-universe time calculation engine (real_world, fractional, or offset).
 */
class ChronologicalEngine extends Model
{
    protected $table = 'chronological_engines';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'engine_title',
        'calculation_algorithm',
        'date_prefix',
        'date_suffix',
        'base_earth_year',
        'base_earth_modifier',
        'base_system_value',
        'temporal_multiplier',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_earth_year' => 'integer',
            'base_earth_modifier' => 'float',
            'base_system_value' => 'float',
            'temporal_multiplier' => 'float',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $flushCaches = static function (): void {
            Cache::forget('active_time_system');
        };

        static::saved($flushCaches);
        static::deleted($flushCaches);
    }

    /**
     * The mission calendar events anchored to this chronological engine.
     */
    public function missionEvents(): HasMany
    {
        return $this->hasMany(MissionCalendar::class, 'chronological_engine_id');
    }
}
