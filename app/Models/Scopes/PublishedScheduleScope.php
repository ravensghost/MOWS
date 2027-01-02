<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Reusable lazy scheduled publishing scope (published_at <= now()) with zero
 * cron or background daemon dependency.
 */
final class PublishedScheduleScope implements Scope
{
    public function __construct(
        private readonly string $column = 'published_at',
    ) {}

    /**
     * Apply the scope to a given Eloquent query builder.
     *
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $qualified = $model->qualifyColumn($this->column);

        $builder->where(static function (Builder $query) use ($qualified): void {
            $query->whereNotNull($qualified)
                ->where($qualified, '<=', now());
        });
    }
}
