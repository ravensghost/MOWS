<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Represents a member-submitted content or safety report with an immutable
 * Frozen Evidence Snapshot captured at submission time.
 */
class ContentReport extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_REVIEWING = 'reviewing';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_DISMISSED = 'dismissed';

    /**
     * Canonical short target tokens mapped to their Eloquent model classes.
     *
     * // [FUTURE: Track 2 | PackBridgeService] Merge Package-registered reportable models via ReportableContentProvider.
     *
     * @var array<string, class-string<Model>>
     */
    public const REPORTABLE_MAP = [
        'folio' => Folio::class,
        'persona' => Persona::class,
        'correspondence_entry' => CorrespondenceEntry::class,
        'correspondence_thread' => CorrespondenceThread::class,
        'encyclopedia_codex' => EncyclopediaCodex::class,
    ];

    /**
     * Standardised moderation reason categories.
     *
     * @var array<string, string>
     */
    public const REASON_CATEGORIES = [
        'harassment' => 'Harassment or Abuse',
        'explicit_untagged' => 'Untagged Mature / L-S-V Content',
        'hate_speech' => 'Hate Speech or Discrimination',
        'spam' => 'Spam or Malicious Links',
        'minor_safety' => 'Child / Minor Safety Concern',
        'copyright_or_ip' => 'Copyright / IP Violation',
        'other' => 'Other Policy Concern',
    ];

    protected $table = 'content_reports';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reporter_user_id',
        'reportable_type',
        'reportable_id',
        'reason_category',
        'reporter_notes',
        'evidence_snapshot',
        'evidence_captured_at',
        'report_status',
        'resolved_by_user_id',
        'resolution_action',
        'resolution_notes',
        'reporter_notified',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reporter_user_id' => 'integer',
            'reportable_id' => 'integer',
            'resolved_by_user_id' => 'integer',
            'evidence_snapshot' => 'array',
            'evidence_captured_at' => 'datetime',
            'reporter_notified' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * Resolve an incoming short token or FQCN to a permitted reportable model class.
     *
     * @return class-string<Model>|null
     */
    public static function resolveReportableClass(string $type): ?string
    {
        $normalised = strtolower(trim($type));

        if (isset(self::REPORTABLE_MAP[$normalised])) {
            return self::REPORTABLE_MAP[$normalised];
        }

        if (in_array($type, self::REPORTABLE_MAP, true)) {
            return $type;
        }

        return null;
    }

    /**
     * Build an immutable Frozen Evidence Snapshot array for a flagged domain record
     * at the moment a report is lodged.
     *
     * @return array<string, mixed>
     */
    public static function captureEvidenceSnapshot(Model $target): array
    {
        $capturedAt = now()->toIso8601String();

        if ($target instanceof CorrespondenceEntry) {
            $target->loadMissing(['user:id,name', 'persona:id,persona_name', 'thread:id,thread_mode,thread_title']);

            return [
                'scope' => 'reported_correspondence_entry',
                'captured_at' => $capturedAt,
                'target_id' => $target->getKey(),
                'thread_title' => $target->thread?->thread_title ?: 'Direct Message',
                'thread_mode' => $target->thread?->thread_mode ?? 'OOC',
                'author_user_id' => $target->user_id,
                'author_name' => $target->persona?->persona_name ?? $target->user?->name ?? 'Unknown',
                'excerpt' => (string) $target->correspondence_text,
                'sent_at' => $target->created_at?->toIso8601String(),
            ];
        }

        if ($target instanceof CorrespondenceThread) {
            $target->loadMissing(['entries.user:id,name', 'entries.persona:id,persona_name']);

            return [
                'scope' => 'reported_correspondence_thread',
                'captured_at' => $capturedAt,
                'target_id' => $target->getKey(),
                'thread_title' => $target->thread_title ?: 'Direct Message',
                'thread_mode' => $target->thread_mode ?? 'OOC',
                'entries' => $target->entries->map(static fn (CorrespondenceEntry $entry): array => [
                    'id' => $entry->id,
                    'author_user_id' => $entry->user_id,
                    'author_name' => $entry->persona?->persona_name ?? $entry->user?->name ?? 'Unknown',
                    'text' => (string) $entry->correspondence_text,
                    'sent_at' => $entry->created_at?->toIso8601String(),
                ])->values()->all(),
            ];
        }

        if ($target instanceof Folio) {
            $target->loadMissing(['author:id,name', 'activePersona:id,persona_name']);

            return [
                'scope' => 'folio',
                'captured_at' => $capturedAt,
                'target_id' => $target->getKey(),
                'title' => $target->folio_title ?: ($target->scene_location ?: "Folio #{$target->id}"),
                'status' => $target->folio_status,
                'author_user_id' => $target->user_id,
                'author_name' => $target->activePersona?->persona_name ?? $target->author?->name ?? 'Unknown',
                'excerpt' => strip_tags((string) $target->folio_text),
                'raw_html' => (string) $target->folio_text,
            ];
        }

        if ($target instanceof Persona) {
            $target->loadMissing(['user:id,name']);

            return [
                'scope' => 'persona',
                'captured_at' => $capturedAt,
                'target_id' => $target->getKey(),
                'title' => $target->persona_name,
                'status' => $target->persona_status,
                'owner_user_id' => $target->user_id,
                'owner_name' => $target->user?->name ?? 'Unassigned',
            ];
        }

        if ($target instanceof EncyclopediaCodex) {
            $target->loadMissing('author:id,name');

            return [
                'scope' => 'encyclopedia_codex',
                'captured_at' => $capturedAt,
                'target_id' => $target->getKey(),
                'title' => $target->article_title,
                'status' => $target->is_visible ? 'published' : 'hidden',
                'author_user_id' => $target->created_by_user_id,
                'author_name' => $target->author?->name ?? 'Staff',
                'excerpt' => strip_tags((string) $target->article_text),
                'raw_html' => (string) $target->article_text,
            ];
        }

        return [
            'scope' => strtolower(class_basename($target)),
            'captured_at' => $capturedAt,
            'target_id' => $target->getKey(),
        ];
    }

    /**
     * Determine whether an immutable evidence snapshot was captured for this report.
     */
    public function hasEvidenceSnapshot(): bool
    {
        return is_array($this->evidence_snapshot) && $this->evidence_snapshot !== [];
    }

    /**
     * Determine whether the reportable target belongs to the private Correspondence system.
     */
    public function isCorrespondenceTarget(): bool
    {
        return in_array($this->reportable_type, [
            CorrespondenceEntry::class,
            CorrespondenceThread::class,
        ], true);
    }

    /**
     * Return a concise human-readable label for the reportable target type.
     */
    public function targetTypeLabel(): string
    {
        return match ($this->reportable_type) {
            Folio::class => 'Folio',
            Persona::class => 'Persona',
            CorrespondenceEntry::class => 'Private Message',
            CorrespondenceThread::class => 'Correspondence Thread',
            EncyclopediaCodex::class => 'Encyclopedia Codex',
            default => class_basename($this->reportable_type),
        };
    }

    /**
     * Scope to unresolved reports awaiting moderation attention.
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('report_status', [self::STATUS_OPEN, self::STATUS_REVIEWING]);
    }

    /**
     * The flagged domain record (Folio, Persona, CorrespondenceEntry, CorrespondenceThread, or EncyclopediaCodex).
     */
    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The member who lodged this report.
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /**
     * The staff member who reviewed or resolved this report.
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }
}
