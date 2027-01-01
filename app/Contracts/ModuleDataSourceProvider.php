<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Typed interface for whitelisted declarative module data sources.
 */
interface ModuleDataSourceProvider
{
    /**
     * Canonical data-source key referenced by declarative module blueprints.
     */
    public function sourceKey(): string;

    /**
     * Resolve read-only data for a declarative module render pass.
     *
     * @param  array<string, mixed>  $context
     * @return array<int|string, mixed>
     */
    public function resolveData(array $context = []): array;
}
