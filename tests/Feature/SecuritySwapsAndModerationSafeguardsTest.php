<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\VerifyAntiBotGuard;
use App\Models\ContentReport;
use App\Models\Folio;
use App\Models\User;
use App\Models\Volume;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Spatie\Honeypot\ProtectAgainstSpam;
use Tests\TestCase;

class SecuritySwapsAndModerationSafeguardsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_write_time_html_sanitizer_strips_scripts_and_keeps_safe_markup(): void
    {
        $dirty = '<p>Safe <strong>text</strong></p><script>alert(1)</script><img src="x" onerror="alert(2)">';
        $cleaned = purify_html($dirty);

        $this->assertStringContainsString('<p>Safe <strong>text</strong></p>', $cleaned);
        $this->assertStringNotContainsString('<script', strtolower($cleaned));
        $this->assertStringNotContainsString('onerror', strtolower($cleaned));
    }

    public function test_honeypot_spam_responder_returns_canonical_ajax_error_envelope(): void
    {
        config([
            'honeypot.enabled' => true,
            'honeypot.name_field_name' => VerifyAntiBotGuard::HONEYPOT_FIELD,
            'honeypot.valid_from_field_name' => VerifyAntiBotGuard::TIMESTAMP_FIELD,
            'honeypot.amount_of_seconds' => 1,
        ]);

        Route::post('/_test/honeypot-check', fn () => response()->json(['status' => 'success']))
            ->middleware(ProtectAgainstSpam::class);

        $response = $this->postJson('/_test/honeypot-check', [
            VerifyAntiBotGuard::HONEYPOT_FIELD => 'bot-filled-value',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['errors' => ['antibot']],
                'redirect',
            ])
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('redirect', null);
    }

    public function test_honeypot_blade_view_has_no_inline_style_attribute(): void
    {
        $rendered = view('vendor.honeypot.honeypotFormFields', [
            'enabled' => true,
            'nameFieldName' => VerifyAntiBotGuard::HONEYPOT_FIELD,
            'validFromFieldName' => VerifyAntiBotGuard::TIMESTAMP_FIELD,
            'encryptedValidFrom' => encrypt(now()->timestamp),
        ])->render();

        $this->assertStringContainsString('class="hidden"', $rendered);
        $this->assertStringNotContainsString('style=', strtolower($rendered));
    }

    public function test_report_captures_frozen_evidence_snapshot_and_survives_target_deletion(): void
    {
        $author = User::factory()->create(['name' => 'Commander Vance']);
        $reporter = User::factory()->create(['name' => 'Ensign Kael']);
        $staff = User::factory()->create(['name' => 'Moderator Talia']);
        $staff->givePermissionTo('manage_content_reports');

        $volume = Volume::create([
            'volume_title' => 'Test Volume',
        ]);

        $folio = Folio::create([
            'volume_id' => $volume->id,
            'user_id' => $author->id,
            'folio_mode' => 'mission',
            'ic_day' => 1,
            'ic_time' => '0800',
            'folio_title' => 'Disputed Briefing',
            'folio_text' => '<p>Original flagged prose.</p>',
            'folio_status' => 'published',
        ]);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'folio',
                'reportable_id' => $folio->id,
                'reason_category' => 'harassment',
                'reporter_notes' => 'Flagged before edit.',
            ])
            ->assertOk();

        $report = ContentReport::firstOrFail();
        $this->assertTrue($report->hasEvidenceSnapshot());
        $this->assertNotNull($report->evidence_captured_at);
        $this->assertSame('Disputed Briefing', $report->evidence_snapshot['title'] ?? null);
        $this->assertSame($author->id, $report->evidence_snapshot['author_user_id'] ?? null);

        // Delete the underlying folio and verify staff can still inspect the frozen snapshot
        $folio->delete();

        $this->actingAs($staff)
            ->getJson(route('admin.content_reports.show', $report->id))
            ->assertOk()
            ->assertJsonPath('data.scoped_preview.from_frozen_snapshot', true)
            ->assertJsonPath('data.evidence_snapshot.title', 'Disputed Briefing');

        // Verify staff can still apply a timed Temporary Mute using the snapshot's author_user_id
        $this->actingAs($staff)
            ->postJson(route('admin.content_reports.moderate', $report->id), [
                'action' => 'mute_user',
                'mute_hours' => 24,
                'resolution_notes' => 'Temporary cooldown.',
                'notify_reporter' => 0,
            ])
            ->assertOk();

        $author->refresh();
        $this->assertTrue($author->isMuted());
        $this->assertSame('Temporary cooldown.', $author->muteReason());
    }

    public function test_temporary_mute_blocks_write_routes_protects_attributes_and_expires(): void
    {
        $user = User::factory()->create();

        Route::post('/_test/muted-write', fn () => response()->json(['status' => 'success']))
            ->middleware(['auth', 'not.muted']);

        // Protected attribute keys cannot be cleared via setAttr()
        $expiresAt = $user->applyTemporaryMute(6, 'Spamming');
        $this->assertTrue($user->isMuted());
        $this->assertSame($expiresAt->toIso8601String(), $user->mutedUntil()?->toIso8601String());

        $user->setAttr('muted_until', '');
        $user->setAttr('mute_reason', '');
        $this->assertTrue($user->fresh()->isMuted());

        // Active mute blocks write route with 403
        $this->actingAs($user)
            ->postJson('/_test/muted-write')
            ->assertStatus(403)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.mute_reason', 'Spamming');

        // Travel past expiry and confirm read-only suspension lifts automatically
        $this->travel(7)->hours();
        $this->assertFalse($user->fresh()->isMuted());

        $this->actingAs($user)
            ->postJson('/_test/muted-write')
            ->assertOk();

        // Ensure AuditLogService remains resolvable in container
        $this->assertInstanceOf(AuditLogService::class, app(AuditLogService::class));
    }
}
