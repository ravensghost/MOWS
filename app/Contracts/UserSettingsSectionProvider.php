<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Typed interface for pluggable user_configurations preference sections.
 */
interface UserSettingsSectionProvider
{
    /**
     * Return preference section descriptors for /dashboard and user_configurations.
     *
     * @return array<int, array<string, mixed>>
     */
    public function settingsSections(): array;
}
