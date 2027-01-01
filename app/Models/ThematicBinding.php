<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\ThematicBindingObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Model;

/**
 * Represents an installed thematic skin package (ThematicBinding)
 * with directory resolution, global default flags, typed per-skin header
 * visibility toggles, native JSON settings, and custom head injection.
 */
#[ObservedBy(ThematicBindingObserver::class)]
class ThematicBinding extends Model
{
    public const CACHE_KEY = 'skin_default';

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
        'settings',
        'header_show_banner',
        'header_show_logo',
        'header_show_title',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_global_default' => 'boolean',
            'settings' => AsArrayObject::class,
            'header_show_banner' => 'boolean',
            'header_show_logo' => 'boolean',
            'header_show_title' => 'boolean',
        ];
    }
}
