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
     * [FUTURE: Track 2 | PackBridgeService] Merge package-registered reportable
     * models (Folio, Persona, Correspondence, EncyclopediaCodex) via ReportableContentProvider.
     *
     * @var array<string, class-string<Model>>
     */
    public const REPORTABLE_MAP = [];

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

        /** @var array<string, class-string<Model>> $map */
        $map = self::REPORTABLE_MAP;

        // [FUTURE: Track 2 | PackBridgeService] Merge ReportableContentProvider maps from active packs here.
        if (isset($map[$normalised])) {
            return $map[$normalised];
        }

        foreach ($map as $modelClass) {
            if ($modelClass === $type) {
                return $modelClass;
            }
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
        // [FUTURE: Track 2 | PackBridgeService] Delegate domain-specific evidence capture
        // to ReportableContentProvider::captureEvidenceSnapshot($target) when installed.
        return [
            'scope' => strtolower(class_basename($target)),
            'captured_at' => now()->toIso8601String(),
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
        return in_array(class_basename((string) $this->reportable_type), [
            'CorrespondenceEntry',
            'CorrespondenceThread',
        ], true);
    }

    /**
     * Return a concise human-readable label for the reportable target type.
     */
    public function targetTypeLabel(): string
    {
        return match (class_basename((string) $this->reportable_type)) {
            'Folio' => 'Folio',
            'Persona' => 'Persona',
            'CorrespondenceEntry' => 'Private Message',
            'CorrespondenceThread' => 'Correspondence Thread',
            'EncyclopediaCodex' => 'Encyclopedia Codex',
            default => class_basename((string) $this->reportable_type),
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
     * The flagged domain record.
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
