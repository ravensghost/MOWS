<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasEditLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Represents an Encyclopedia Codex reference article with shared edit locking.
 */
class EncyclopediaCodex extends Model
{
    use HasEditLock;

    protected $table = 'encyclopedia_codex';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'article_title',
        'article_url',
        'article_category',
        'article_text',
        'is_visible',
        'created_by_user_id',
        'locked_by_user_id',
        'locked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'created_by_user_id' => 'integer',
            'locked_by_user_id' => 'integer',
            'locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EncyclopediaCodex $article): void {
            if (empty($article->article_url)) {
                $article->article_url = Str::slug($article->article_title);
            }
            if (empty($article->created_by_user_id) && auth()->check()) {
                $article->created_by_user_id = auth()->id();
            }
        });
    }

    /**
     * The user account that created this encyclopedia article.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Return a human-readable label for edit-lock notifications and banners.
     */
    public function editLockDisplayLabel(): string
    {
        $title = trim((string) ($this->article_title ?? ''));

        return $title !== ''
            ? "Encyclopedia Codex: {$title}"
            : "Encyclopedia Codex #{$this->id}";
    }

    /**
     * Return the canonical resource type name for edit-lock telemetry.
     */
    public function editLockResourceType(): string
    {
        return 'Encyclopedia Codex';
    }
}
