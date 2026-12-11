<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ContentReport extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_REVIEWING = 'reviewing';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_DISMISSED = 'dismissed';

    /**
     * Canonical short target tokens mapped to their Eloquent model classes.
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

    protected $fillable = [
        'reporter_user_id',
        'reportable_type',
        'reportable_id',
        'reason_category',
        'reporter_notes',
        'report_status',
        'resolved_by_user_id',
        'resolution_action',
        'resolution_notes',
        'reporter_notified',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'reporter_user_id' => 'integer',
            'reportable_id' => 'integer',
            'resolved_by_user_id' => 'integer',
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