<?php

declare(strict_types=1);

namespace App\Models\Traits;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Shared Blank Core trait providing relational key-value attribute storage
 * (`*_attributes` tables) with eager-loaded reads, staged pre-save writes,
 * transactional batch flushing, and optional protected-key enforcement.
 *
 * Consuming models must define a `HasMany` relationship matching
 * `normalisedAttributesRelationName()` (default: `attributes`) whose rows
 * store `attribute_key` and `attribute_value`.
 */
trait HasNormalisedAttributes
{
    /**
     * Pending normalised attributes queued via fill(), mutators, or setAttr() before save().
     *
     * @var array<string, ?string>
     */
    protected array $pendingNormalisedAttributes = [];

    /**
     * Automatically boot saving/saved lifecycle hooks for every consuming Eloquent model.
     */
    protected static function bootHasNormalisedAttributes(): void
    {
        static::saving(static function (self $model): void {
            foreach (static::normalisedAttributeKeys() as $key) {
                if (array_key_exists($key, $model->attributes)) {
                    $model->stageNormalisedAttribute($key, $model->attributes[$key]);
                    unset($model->attributes[$key]);
                }
            }
        });

        static::saved(static function (self $model): void {
            $model->flushPendingNormalisedAttributes();
        });
    }

    /**
     * Return the list of attribute keys routed to the normalised `*_attributes` table.
     * Supports both British (`NORMALISED_ATTRIBUTES`) and legacy (`NORMALIZED_ATTRIBUTES`) constants.
     *
     * @return list<string>
     */
    public static function normalisedAttributeKeys(): array
    {
        if (defined('static::NORMALISED_ATTRIBUTES') && is_array(static::NORMALISED_ATTRIBUTES)) {
            return static::NORMALISED_ATTRIBUTES;
        }

        if (defined('static::NORMALIZED_ATTRIBUTES') && is_array(static::NORMALIZED_ATTRIBUTES)) {
            return static::NORMALIZED_ATTRIBUTES;
        }

        return [];
    }

    /**
     * Determine whether an attribute key is protected from standard `setAttr()` / `removeAttr()` writes.
     * Models such as User override this to guard internal security and moderation keys.
     */
    public static function isProtectedAttributeKey(string $key): bool
    {
        return false;
    }

    /**
     * Return the Eloquent relationship method name storing the normalised attribute rows.
     */
    protected function normalisedAttributesRelationName(): string
    {
        return 'attributes';
    }

    /**
     * Stage a normalised attribute value in memory to be flushed when the model saves.
     */
    protected function stageNormalisedAttribute(string $key, mixed $value): void
    {
        $this->pendingNormalisedAttributes[$key] = $this->normaliseAttributeValue($value);
    }

    /**
     * Convert a PHP value into its canonical nullable string representation for `attribute_value`.
     */
    protected function normaliseAttributeValue(mixed $value): ?string
    {
        if ($value instanceof Carbon) {
            return $value->toDateString();
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            return (string) json_encode($value);
        }

        return (string) $value;
    }

    /**
     * Retrieve a normalised attribute from pending staged values or the eager-loaded relation.
     */
    public function getAttr(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->pendingNormalisedAttributes)) {
            return $this->pendingNormalisedAttributes[$key] ?? $default;
        }

        if (! $this->exists) {
            return $default;
        }

        $relationName = $this->normalisedAttributesRelationName();
        $relations = $this->getRelations();

        if (! isset($relations[$relationName])) {
            $this->load($relationName);
            $relations = $this->getRelations();
        }

        $found = $relations[$relationName]->firstWhere('attribute_key', $key);

        return $found !== null && $found->attribute_value !== null ? $found->attribute_value : $default;
    }

    /**
     * Persist (or stage if unsaved) a single normalised attribute key-value pair.
     * Keys flagged by `static::isProtectedAttributeKey()` are strictly ignored here.
     */
    public function setAttr(string $key, mixed $value): void
    {
        $this->writeNormalisedAttribute($key, $value, allowProtected: false);
    }

    /**
     * Persist (or stage if unsaved) multiple normalised attributes atomically.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function setAttrs(array $attributes): void
    {
        if ($attributes === []) {
            return;
        }

        if (! $this->exists) {
            foreach ($attributes as $key => $value) {
                $this->writeNormalisedAttribute((string) $key, $value, allowProtected: false);
            }

            return;
        }

        DB::transaction(function () use ($attributes): void {
            foreach ($attributes as $key => $value) {
                $this->writeNormalisedAttribute((string) $key, $value, allowProtected: false);
            }
        });
    }

    /**
     * Synchronise the model's normalised attributes to match `$attributes`,
     * removing stale non-protected keys not present in `$attributes` or `$preserveKeys`.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $preserveKeys
     */
    public function syncAttrs(array $attributes, array $preserveKeys = []): void
    {
        if (! $this->exists) {
            foreach ($attributes as $key => $value) {
                $this->writeNormalisedAttribute((string) $key, $value, allowProtected: false);
            }

            return;
        }

        $keepKeys = array_values(array_unique(array_merge(
            array_map('strval', array_keys($attributes)),
            $preserveKeys
        )));

        DB::transaction(function () use ($attributes, $keepKeys): void {
            $relationName = $this->normalisedAttributesRelationName();

            $existingKeys = $this->{$relationName}()
                ->pluck('attribute_key')
                ->all();

            foreach ($existingKeys as $existingKey) {
                $keyString = (string) $existingKey;
                if (! in_array($keyString, $keepKeys, true) && ! static::isProtectedAttributeKey($keyString)) {
                    $this->removeAttr($keyString);
                }
            }

            foreach ($attributes as $key => $value) {
                $this->writeNormalisedAttribute((string) $key, $value, allowProtected: false);
            }
        });
    }

    /**
     * Delete a normalised attribute row (unless protected) and keep the in-memory relation in sync.
     */
    public function removeAttr(string $key): void
    {
        if (static::isProtectedAttributeKey($key)) {
            return;
        }

        unset($this->pendingNormalisedAttributes[$key]);

        if (! $this->exists) {
            return;
        }

        $relationName = $this->normalisedAttributesRelationName();

        $this->{$relationName}()
            ->where('attribute_key', $key)
            ->delete();

        $relations = $this->getRelations();
        if (isset($relations[$relationName])) {
            $collection = $relations[$relationName]->reject(
                static fn ($item): bool => $item->attribute_key === $key
            );
            $this->setRelation($relationName, $collection);
        }
    }

    /**
     * Return all normalised attributes as a flat associative array (`attribute_key => attribute_value`),
     * merging persisted rows with any unsaved pending values.
     *
     * @return array<string, ?string>
     */
    public function getAttrsArray(bool $excludeProtected = false): array
    {
        $result = [];

        if ($this->exists) {
            $relationName = $this->normalisedAttributesRelationName();
            $relations = $this->getRelations();

            if (! isset($relations[$relationName])) {
                $this->load($relationName);
                $relations = $this->getRelations();
            }

            foreach ($relations[$relationName] as $row) {
                $key = (string) $row->attribute_key;
                if ($excludeProtected && static::isProtectedAttributeKey($key)) {
                    continue;
                }
                $result[$key] = $row->attribute_value !== null ? (string) $row->attribute_value : null;
            }
        }

        foreach ($this->pendingNormalisedAttributes as $key => $value) {
            if ($excludeProtected && static::isProtectedAttributeKey($key)) {
                continue;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * Flush all staged normalised attributes into the database inside a transaction.
     */
    protected function flushPendingNormalisedAttributes(): void
    {
        if ($this->pendingNormalisedAttributes === []) {
            return;
        }

        $pending = $this->pendingNormalisedAttributes;
        $this->pendingNormalisedAttributes = [];

        DB::transaction(function () use ($pending): void {
            foreach ($pending as $key => $value) {
                $this->writeNormalisedAttribute($key, $value, allowProtected: false);
            }
        });
    }

    /**
     * Persist a protected internal attribute key and keep the in-memory relation in sync.
     */
    protected function writeProtectedAttribute(string $key, ?string $value): void
    {
        $this->writeNormalisedAttribute($key, $value, allowProtected: true);
    }

    /**
     * Internal writer shared by `setAttr()`, `setAttrs()`, and `writeProtectedAttribute()`.
     */
    protected function writeNormalisedAttribute(string $key, mixed $value, bool $allowProtected): void
    {
        if (! $allowProtected && static::isProtectedAttributeKey($key)) {
            return;
        }

        $storedValue = $this->normaliseAttributeValue($value);

        if (! $this->exists) {
            $this->pendingNormalisedAttributes[$key] = $storedValue;

            return;
        }

        unset($this->pendingNormalisedAttributes[$key]);

        $relationName = $this->normalisedAttributesRelationName();

        $record = $this->{$relationName}()->updateOrCreate(
            ['attribute_key' => $key],
            ['attribute_value' => $storedValue]
        );

        $relations = $this->getRelations();
        if (isset($relations[$relationName])) {
            $collection = $relations[$relationName]->reject(
                static fn ($item): bool => $item->attribute_key === $key
            );
            $collection->push($record);
            $this->setRelation($relationName, $collection);
        }
    }
}
