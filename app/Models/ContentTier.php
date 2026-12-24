<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Represents an L-S-V (Language, Sex, Violence) content maturity rating tier.
 */
class ContentTier extends Model
{
    protected $table = 'content_tiers';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tier_category',
        'tier_level',
        'tier_title',
        'category_sort_order',
        'tier_sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'tier_level' => 'integer',
            'category_sort_order' => 'integer',
            'tier_sort_order' => 'integer',
        ];
    }
}
