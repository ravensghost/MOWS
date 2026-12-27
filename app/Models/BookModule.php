<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasNormalisedAttributes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * First-class Eloquent Pivot model for `book_modules`, storing per-Book
 * module placement alongside normalised key-value settings and two-part
 * access clearance in `book_module_attributes`.
 */
class BookModule extends Pivot
{
    use HasNormalisedAttributes;

    /**
     * `book_modules` uses an auto-incrementing `id` primary key referenced by `book_module_attributes`.
     */
    public $incrementing = true;

    protected $table = 'book_modules';

    /**
     * Reserved clearance metadata keys stored in `book_module_attributes`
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
        ];
    }

    /**
     * The Book this module instance is attached to.
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_id');
    }

    /**
     * The Module template attached by this pivot row.
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    /**
     * The GridModule cell this module instance occupies.
     */
    public function gridModule(): BelongsTo
    {
        return $this->belongsTo(GridModule::class, 'grid_module_id');
    }

    /**
     * Normalised key-value attributes belonging to this BookModule placement.
     */
    public function attributes(): HasMany
    {
        return $this->hasMany(BookModuleAttribute::class, 'book_module_id');
    }

    /**
     * Return only display configuration attributes (excluding clearance metadata keys).
     *
     * @return array<string, ?string>
     */
    public function configAttributesArray(): array
    {
        $all = $this->getAttrsArray();

        foreach (self::CLEARANCE_ATTRIBUTE_KEYS as $reserved) {
            unset($all[$reserved]);
        }

        return $all;
    }

    /**
     * Transparent accessor exposing `book_module_attributes` config pairs via `$pivot->book_config`.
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
            get: fn (): string => strtolower(trim((string) $this->getAttr('access_clearance', 'public'))) ?: 'public',
        );
    }

    /**
     * Transparent accessor exposing the optional Spatie permission gate.
     */
    protected function requiredPermission(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $perm = trim((string) ($this->getAttr('required_permission') ?? ''));

                return $perm !== '' ? $perm : null;
            },
        );
    }
}
