<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a lifecycle publication state for Volumes (e.g., active, archived, planned).
 */
class PublicationState extends Model
{
    protected $table = 'publication_states';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'state_title',
        'state_token',
        'state_sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state_sort_order' => 'integer',
        ];
    }

    /**
     * The story volumes currently assigned this publication state.
     */
    public function volumes(): HasMany
    {
        return $this->hasMany(Volume::class, 'publication_state_id');
    }
}
