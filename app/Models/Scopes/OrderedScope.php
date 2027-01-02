<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Parameterised reusable scope applying canonical {entity}_sort_order ascending ordering.
 */
final class OrderedScope implements Scope
{
    public function __construct(
        private readonly string $column = 'sort_order',
        private readonly string $direction = 'asc',
    ) {}

    /**
     * Apply the scope to a given Eloquent query builder.
     *
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $dir = strtolower($this->direction) === 'desc' ? 'desc' : 'asc';

        $builder->orderBy($model->qualifyColumn($this->column), $dir);
    }
}
