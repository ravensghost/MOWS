<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores a normalised default setting key-value pair belonging to a Module template.
 */
class ModuleAttribute extends Model
{
    protected $table = 'module_attributes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'module_id',
        'attribute_key',
        'attribute_value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'module_id' => 'integer',
        ];
    }

    /**
     * The Module template that owns this default attribute.
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }
}
