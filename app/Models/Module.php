<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ModuleRenderMode;
use App\Observers\ModuleObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\ArrayObject;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Represents a reusable CMS module template attached to Books via `book_modules`,
 * with default settings stored in the native JSON `default_settings` column.
 *
 * @property ArrayObject<string, mixed>|null $default_settings
 * @property ModuleRenderMode|null $render_mode
 */
#[ObservedBy(ModuleObserver::class)]
class Module extends Model
{
    use HasFactory;

    public const CACHE_KEY = 'modules_manifest';

    protected $table = 'modules';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'module_title',
        'module_token',
        'render_mode',
        'default_settings',
        'module_default_settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_settings' => AsArrayObject::class,
            'render_mode' => ModuleRenderMode::class,
        ];
    }

    /**
     * Backwards-compatible accessor/mutator routing `$module->module_default_settings`
     * to the native JSON `default_settings` column.
     */
    protected function moduleDefaultSettings(): Attribute
    {
        return Attribute::make(
            get: fn (): array => $this->default_settings ? $this->default_settings->getArrayCopy() : [],
            set: static function (mixed $value): array {
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    $value = is_array($decoded) ? $decoded : [];
                }

                return [
                    'default_settings' => is_array($value) ? $value : [],
                ];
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
                'settings',
            ])
            ->withTimestamps();
    }
}
