<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Groups Distinctions into logical catalogues (e.g., Fleet Citations, Campaign Ribbons).
 */
class DistinctionCatalogue extends Model
{
    protected $table = 'distinction_catalogues';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'catalogue_title',
    ];

    /**
     * The distinctions belonging to this catalogue.
     */
    public function distinctions(): HasMany
    {
        return $this->hasMany(Distinction::class, 'distinction_catalogue_id');
    }
}
