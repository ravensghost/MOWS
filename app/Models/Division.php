<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Division extends Model
{
    protected $table = 'divisions';

    protected $guarded = [];

    protected $casts = [
        'division_catalogue_id' => 'integer',
        'insignia_catalogue_id' => 'integer',
        'division_sort_order'   => 'integer',
        'is_visible'            => 'boolean',
    ];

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

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class, 'division_id')
            ->orderBy('assignment_sort_order');
    }

    public function positions(): HasMany
    {
        return $this->assignments();
    }

    public function insigniaCatalogue(): BelongsTo
    {
        return $this->belongsTo(InsigniaCatalogue::class, 'insignia_catalogue_id');
    }

    public function rankSet(): BelongsTo
    {
        return $this->insigniaCatalogue();
    }

    public function divisionCatalogue(): BelongsTo
    {
        return $this->belongsTo(DivisionCatalogue::class, 'division_catalogue_id');
    }
}