<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Typed interface for Sanctum {domain}:{action} token ability registration.
 */
interface TokenAbilityProvider
{
    /**
     * Return registered Sanctum abilities keyed by ability token with descriptions.
     *
     * @return array<string, string>
     */
    public function tokenAbilities(): array;
}
