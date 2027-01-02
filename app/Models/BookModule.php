<?php

declare(strict_types=1);

namespace App\Models;

use App\Policies\BookPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\ArrayObject;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * First-class Eloquent Pivot model for `book_modules`, storing per-Book
 * module placement alongside native JSON `settings` and two-part access clearance.
 *
 * @property ArrayObject<string, mixed>|null $settings
 * @property-read string $access_clearance
 * @property-read string|null $required_permission
 * @property-read array<string, mixed> $book_config
 */
#[UsePolicy(BookPolicy::class)]
class BookModule extends Pivot
{
    public $incrementing = true;

    protected $table = 'book_modules';

    /**
     * Reserved clearance metadata keys stored in `settings`
     * that are excluded from module display settings (`configAttributesArray()`).
     *
     * @var list<string>
     */
    public const CLEARANCE_ATTRIBUTE_KEYS = [
        'access_clearance',
        'required_permission',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'book_id',
        'module_id',
        'grid_module_id',
        'module_sort_order',
        'is_visible',
        'settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'book_id' => 'integer',
            'module_id' => 'integer',
            'grid_module_id' => 'integer',
            'module_sort_order' => 'integer',
            'is_visible' => 'boolean',
            'settings' => AsArrayObject::class,
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    public function gridModule(): BelongsTo
    {
        return $this->belongsTo(GridModule::class, 'grid_module_id');
    }

    /**
     * Return only display configuration attributes (excluding clearance metadata keys).
     *
     * @return array<string, mixed>
     */
    public function configAttributesArray(): array
    {
        $all = $this->settings ? $this->settings->getArrayCopy() : [];

        foreach (self::CLEARANCE_ATTRIBUTE_KEYS as $reserved) {
            unset($all[$reserved]);
        }

        return $all;
    }

    /**
     * Transparent accessor exposing display config pairs via `$pivot->book_config`.
     */
    protected function bookConfig(): Attribute
    {
        return Attribute::make(
            get: fn (): array => $this->configAttributesArray(),
        );
    }

    /**
     * Transparent accessor exposing the normalised audience (`public`, `guest`, or `auth`).
     */
    protected function accessClearance(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $all = $this->settings ? $this->settings->getArrayCopy() : [];

                return strtolower(trim((string) ($all['access_clearance'] ?? 'public'))) ?: 'public';
            },
        );
    }

    /**
     * Transparent accessor exposing the optional Spatie permission gate.
     */
    protected function requiredPermission(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $all = $this->settings ? $this->settings->getArrayCopy() : [];
                $perm = trim((string) ($all['required_permission'] ?? ''));

                return $perm !== '' ? $perm : null;
            },
        );
    }
}
