<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stores a database-driven semantic lexicon token and its multi-locale translation payloads.
 */
class LexiconCodex extends Model
{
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
}
