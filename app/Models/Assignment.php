<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Represents a duty assignment (billet/position) within an organisational Division.
 */
class Assignment extends Model
{
    protected $table = 'assignments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'division_id',
        'assignment_title',
        'assignment_synopsis',
        'maximum_occupants',
        'is_recruitment_open',
        'assignment_sort_order',
        'is_visible',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'division_id' => 'integer',
            'maximum_occupants' => 'integer',
            'is_recruitment_open' => 'boolean',
            'assignment_sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $flushCaches = static function (): void {
            Cache::forget('module_personae_table_divisions');
            Cache::forget('module_division_synopses_divisions');
        };

        static::saved($flushCaches);
        static::deleted($flushCaches);
    }

    /**
     * The parent organisational division this assignment belongs to.
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'division_id');
    }

    /**
     * Legacy alias for division().
     */
    public function section(): BelongsTo
    {
        return $this->division();
    }

    /**
     * The personae currently assigned to this billet.
     */
    public function personae(): HasMany
    {
        return $this->hasMany(Persona::class, 'assignment_id');
    }

    /**
     * Legacy alias for personae().
     */
    public function characters(): HasMany
    {
        return $this->personae();
    }
}
