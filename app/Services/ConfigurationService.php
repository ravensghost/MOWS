<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Configuration;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Central Blank Core configuration store backed by the plain-array
 * `configurations_global` cache key.
 */
class ConfigurationService
{
    public const CACHE_KEY = Configuration::CACHE_KEY;

    /**
     * Retrieve all global configurations as a plain key-value array
     * (excluding legacy `theme_%` token rows whilst retaining `theme_governance`).
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, static function (): array {
                return Configuration::query()
                    ->where(static function ($query): void {
                        $query->whereNot('configuration_token', 'like', 'theme_%')
                            ->orWhere('configuration_token', 'theme_governance');
                    })
                    ->pluck('configuration_payload', 'configuration_token')
                    ->toArray();
            });
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Retrieve a single configuration value by token, falling back to `$default`.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $settings = $this->all();

        if (! array_key_exists($key, $settings) || $settings[$key] === null || $settings[$key] === '') {
            return $default;
        }

        return $settings[$key];
    }

    /**
     * Evaluate a boolean configuration flag or feature toggle.
     */
    public function isEnabled(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        if ($value === null) {
            return $default;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'enabled', 'on'], true);
    }

    /**
     * Persist a configuration token and automatically flush the global cache
     * via Configuration::booted().
     */
    public function set(string $key, mixed $value): Configuration
    {
        $payload = is_bool($value)
            ? ($value ? '1' : '0')
            : ($value === null ? null : (string) $value);

        return Configuration::updateOrCreate(
            ['configuration_token' => $key],
            ['configuration_payload' => $payload]
        );
    }

    /**
     * Explicitly flush the cached global configuration array.
     */
    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
