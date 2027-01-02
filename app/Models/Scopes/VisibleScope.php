<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Reusable query scope constraining records to is_visible = true.
 *
 * Apply opt-in on public queries rather than as an unconditional global scope
 * so Filament 5 Admin Resources continue to display hidden/draft records.
 */
final class VisibleScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     *
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('is_visible'), true);
    }
}
