<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Stores a database-driven semantic lexicon token and its multi-locale translation payloads.
 */
class LexiconCodex extends Model
{
    public const CACHE_KEY_PREFIX = 'lexicon_codex_';

    protected $table = 'lexicon_codex';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'semantic_token',
        'prefix_group_title',
        'group_title',
        'default_lexicon_string',
        'translation_payloads',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'prefix_group_title' => 'NotDefinedRight',
        'group_title' => 'NotDefinedRight',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'translation_payloads' => 'array',
        ];
    }

    /**
     * Automatically flush cached lexicon dictionaries whenever a token changes.
     */
    protected static function booted(): void
    {
        $flushCaches = static function (self $entry): void {
            Cache::forget(self::CACHE_KEY_PREFIX.'gb');

            $activeLocale = app()->getLocale();
            if ($activeLocale !== '' && $activeLocale !== 'gb') {
                Cache::forget(self::CACHE_KEY_PREFIX.$activeLocale);
            }

            if (is_array($entry->translation_payloads)) {
                foreach (array_keys($entry->translation_payloads) as $locale) {
                    Cache::forget(self::CACHE_KEY_PREFIX.$locale);
                }
            }
        };

        static::saved($flushCaches);
        static::deleted($flushCaches);
    }
}
