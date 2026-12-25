<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

/**
 * Represents a reusable CMS module template that can be attached to Books via book_modules.
 */
class Module extends Model
{
    use HasFactory;

    public const CACHE_KEY = 'modules_manifest';

    public const LEGACY_CACHE_KEY = 'mows_modules_manifest';

    protected $table = 'modules';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'module_title',
        'module_token',
        'module_default_settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'module_default_settings' => 'array',
        ];
    }

    /**
     * Automatically flush cached module manifests whenever a module record changes.
     */
    protected static function booted(): void
    {
        $flushCache = static function (): void {
            Cache::forget(self::CACHE_KEY);
            Cache::forget(self::LEGACY_CACHE_KEY);
        };

        static::saved($flushCache);
        static::deleted($flushCache);
    }

    /**
     * The books this module is attached to.
     */
    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class, 'book_modules', 'module_id', 'book_id')
            ->withPivot([
                'id',
                'grid_module_id',
                'module_sort_order',
                'book_config',
                'access_clearance',
                'is_visible',
            ])
            ->withCasts([
                'book_config' => 'array',
                'is_visible' => 'boolean',
            ])
            ->withTimestamps();
    }
}
