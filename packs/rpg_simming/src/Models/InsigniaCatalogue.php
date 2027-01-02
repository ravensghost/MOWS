<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Groups ordered Insignia badges into a named catalogue linked to one or more Divisions.
 */
class InsigniaCatalogue extends Model
{
    protected $table = 'insignia_catalogues';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'catalogue_title',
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
     * The ordered insignia badges belonging to this catalogue.
     */
    public function insignia(): HasMany
    {
        return $this->hasMany(Insignia::class, 'insignia_catalogue_id')->orderBy('insignia_sort_order');
    }

    /**
     * Legacy alias for insignia().
     */
    public function ranks(): HasMany
    {
        return $this->insignia();
    }

    /**
     * The organisational divisions linked to this insignia catalogue.
     */
    public function divisions(): HasMany
    {
        return $this->hasMany(Division::class, 'insignia_catalogue_id');
    }

    /**
     * Legacy alias for divisions().
     */
    public function sections(): HasMany
    {
        return $this->divisions();
    }
}
