<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Represents an installed thematic skin package (ThematicBinding)
 * with directory resolution, global default flags, and custom head injection.
 */
class ThematicBinding extends Model
{
    protected $table = 'thematic_bindings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'binding_title',
        'directory_name',
        'package_version',
        'is_active',
        'is_global_default',
        'custom_head_injection',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_global_default' => 'boolean',
        ];
    }
}
