<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Represents an organisational division (department) with colour binding,
 * linked insignia catalogue, and ordered duty assignments.
 */
class Division extends Model
{
    protected $table = 'divisions';

    /**
     * @var array<int, string>
     */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'division_catalogue_id' => 'integer',
            'insignia_catalogue_id' => 'integer',
            'division_sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $flushCaches = static function (): void {
            Cache::forget('global_division_colours');
            Cache::forget('module_personae_table_divisions');
            Cache::forget('module_division_synopses_divisions');
        };

        static::saved($flushCaches);
        static::deleted($flushCaches);
    }

    /**
     * The ordered duty assignments belonging to this division.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class, 'division_id')
            ->orderBy('assignment_sort_order');
    }

    /**
     * Legacy alias for assignments().
     */
    public function positions(): HasMany
    {
        return $this->assignments();
    }

    /**
     * The insignia catalogue linked to this division.
     */
    public function insigniaCatalogue(): BelongsTo
    {
        return $this->belongsTo(InsigniaCatalogue::class, 'insignia_catalogue_id');
    }

    /**
     * Legacy alias for insigniaCatalogue().
     */
    public function rankSet(): BelongsTo
    {
        return $this->insigniaCatalogue();
    }

    /**
     * The parent division catalogue (sub-roster) this division belongs to.
     */
    public function divisionCatalogue(): BelongsTo
    {
        return $this->belongsTo(DivisionCatalogue::class, 'division_catalogue_id');
    }
}
