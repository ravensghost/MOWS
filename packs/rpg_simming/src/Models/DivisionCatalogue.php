<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Groups organisational Divisions into sub-rosters or thematic catalogues.
 */
class DivisionCatalogue extends Model
{
    protected $table = 'division_catalogues';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'catalogue_title',
        'catalogue_synopsis',
        'is_visible',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
        ];
    }

    /**
     * The organisational divisions assigned to this catalogue.
     */
    public function divisions(): HasMany
    {
        return $this->hasMany(Division::class, 'division_catalogue_id');
    }
}
