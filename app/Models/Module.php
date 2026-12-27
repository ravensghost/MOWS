<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasNormalisedAttributes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Represents a reusable CMS module template attached to Books via `book_modules`,
 * with default settings stored cleanly as key-value rows in `module_attributes`.
 */
class Module extends Model
{
    use HasFactory, HasNormalisedAttributes;

    public const CACHE_KEY = 'modules_manifest';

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
     * Automatically flush cached module manifests whenever a module record changes.
     */
    protected static function booted(): void
    {
        $flushCache = static function (): void {
            Cache::forget(self::CACHE_KEY);
        };

        static::saved($flushCache);
        static::deleted($flushCache);
    }

    /**
     * Normalised default setting attributes belonging to this Module template.
     */
    public function attributes(): HasMany
    {
        return $this->hasMany(ModuleAttribute::class, 'module_id');
    }

    /**
     * Transparent accessor/mutator routing legacy `$module->module_default_settings`
     * reads and mass-assignments to `module_attributes` with zero JSON column.
     */
    protected function moduleDefaultSettings(): Attribute
    {
        return Attribute::make(
            get: fn (): array => $this->getAttrsArray(),
            set: function (mixed $value): array {
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    $value = is_array($decoded) ? $decoded : [];
                }

                if (is_array($value)) {
                    foreach ($value as $key => $val) {
                        $this->stageNormalisedAttribute((string) $key, $val);
                    }
                }

                return [];
            },
        );
    }

    /**
     * The books this module is attached to via the BookModule pivot model.
     */
    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class, 'book_modules', 'module_id', 'book_id')
            ->using(BookModule::class)
            ->withPivot([
                'id',
                'grid_module_id',
                'module_sort_order',
                'is_visible',
            ])
            ->withTimestamps();
    }
}
