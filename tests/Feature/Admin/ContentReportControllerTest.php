<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Mail\NotificationMail;
use App\Models\Book;
use App\Models\Configuration;
use App\Models\ContentReport;
use App\Models\CorrespondenceEntry;
use App\Models\CorrespondenceParticipant;
use App\Models\CorrespondenceThread;
use App\Models\Folio;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\Persona;
use App\Models\PublicationState;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\ContentReportController <-> resources/views/admin/content_reports.blade.php,
 * covering user content reporting, folio quarantine & audit logging, persona moderation locking,
 * private correspondence report guards, reporter closure notifications, and 401/403 boundaries.
 */
class ContentReportControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure public-submissions rate limiter starts clean on each test run.
        Cache::flush();
    }

    private function createPublishedFolio(User $author): Folio
    {
        $persona = Persona::create([
            'user_id' => $author->id,
            'persona_name' => 'Author Persona',
            'persona_status' => 'active',
        ]);

        $shelf = Shelf::create([
            'shelf_title' => 'Moderation Test Shelf',
            'shelf_sort_order' => 1,
        ]);

        $state = PublicationState::firstOrCreate(
            ['state_token' => 'active'],
            [
                'state_title' => 'Active',
                'state_sort_order' => 1,
            ]
        );

        $volume = Volume::create([
            'shelf_id' => $shelf->id,
            'publication_state_id' => $state->id,
            'volume_title' => 'Moderation Test Volume',
            'volume_sort_order' => 1,
        ]);

        return Folio::create([
            'volume_id' => $volume->id,
            'user_id' => $author->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'folio_title' => 'Flagged Scene',
            'ic_day' => 1,
            'ic_time' => '0800',
            'scene_location' => 'Main Deck',
            'content_tier_l' => 1,
            'content_tier_s' => 1,
            'content_tier_v' => 1,
            'folio_text' => '<p>Reported folio prose content.</p>',
            'folio_status' => 'published',
        ]);
    }

    #[Test]
    public function authenticated_user_can_submit_report_and_quarantine_folio_logs_audit_entry(): void
    {
        $reporter = User::factory()->member()->create();
        $author = User::factory()->member()->create();
        $moderator = User::factory()->webmaster()->create();

        $folio = $this->createPublishedFolio($author);

        $submitResponse = $this->actingAs($reporter)->postJson('/reports', [
            'reportable_type' => 'folio',
            'reportable_id' => $folio->id,
            'reason_category' => 'explicit_untagged',
            'reporter_notes' => 'Contains mature scene text without rating tag.',
        ]);

        $submitResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $reportId = (int) $submitResponse->json('data.id');

        $this->assertDatabaseHas('content_reports', [
            'id' => $reportId,
            'reporter_user_id' => $reporter->id,
            'reportable_type' => Folio::class,
            'reportable_id' => $folio->id,
            'reason_category' => 'explicit_untagged',
            'report_status' => 'open',
        ]);

        $moderateResponse = $this->actingAs($moderator)->postJson("/admin/content-reports/{$reportId}/moderate", [
            'action' => 'quarantine',
            'resolution_notes' => 'Reverted to draft pending rating review.',
            'notify_reporter' => false,
        ]);

        $moderateResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('folios', [
            'id' => $folio->id,
            'folio_status' => 'draft',
        ]);

        $this->assertDatabaseHas('content_reports', [
            'id' => $reportId,
            'report_status' => 'resolved',
            'resolution_action' => 'quarantine',
            'resolved_by_user_id' => $moderator->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $moderator->id,
            'action' => 'content_report.quarantine',
            'target_type' => 'ContentReport',
            'target_id' => $reportId,
        ]);
    }

    #[Test]
    public function non_participant_cannot_report_private_correspondence(): void
    {
        $participantA = User::factory()->member()->create();
        $participantB = User::factory()->member()->create();
        $outsider = User::factory()->member()->create();

        $thread = CorrespondenceThread::create([
            'thread_mode' => 'OOC',
            'thread_title' => 'Private Thread',
        ]);

        CorrespondenceParticipant::create([
            'correspondence_thread_id' => $thread->id,
            'user_id' => $participantA->id,
            'last_read_at' => now(),
        ]);

        CorrespondenceParticipant::create([
            'correspondence_thread_id' => $thread->id,
            'user_id' => $participantB->id,
        ]);

        $entry = CorrespondenceEntry::create([
            'correspondence_thread_id' => $thread->id,
            'user_id' => $participantB->id,
            'correspondence_text' => 'Confidential private message.',
        ]);

        $response = $this->actingAs($outsider)->postJson('/reports', [
            'reportable_type' => 'correspondence_entry',
            'reportable_id' => $entry->id,
            'reason_category' => 'harassment',
            'reporter_notes' => 'Attempting unauthorised access via report.',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseMissing('content_reports', [
            'reporter_user_id' => $outsider->id,
            'reportable_type' => CorrespondenceEntry::class,
            'reportable_id' => $entry->id,
        ]);
    }

    #[Test]
    public function locking_persona_blocks_public_bio_for_standard_users_and_allows_moderators(): void
    {
        $grid = Grid::whereHas('gridModules')->first();
        if (! $grid) {
            $grid = Grid::create(['grid_title' => 'Bio Test Grid '.uniqid()]);
            foreach (Book::RESERVED_SHELL_SLOTS as $idx => $slot) {
                GridModule::create([
                    'grid_id' => $grid->id,
                    'grid_module_title' => $slot,
                    'column_span' => 12,
                    'row_span' => 1,
                    'grid_module_sort_order' => $idx,
                ]);
            }
        }

        $bioBook = Book::firstOrCreate(
            ['book_url' => '/bio'],
            [
                'book_title' => 'Persona Bio',
                'is_published' => true,
                'grid_id' => $grid->id,
            ]
        );

        if (! $bioBook->grid || $bioBook->grid->gridModules->isEmpty()) {
            $bioBook->update(['grid_id' => $grid->id]);
        }

        $bioBook->setAttrs(Book::defaultLayoutAttributesForUrl('/bio'));
        $owner = User::factory()->member()->create();
        $visitor = User::factory()->member()->create();
        $moderator = User::factory()->webmaster()->create();

        $persona = Persona::create([
            'user_id' => $owner->id,
            'persona_name' => 'Flagged Persona',
            'persona_status' => 'active',
        ]);

        $report = ContentReport::create([
            'reporter_user_id' => $visitor->id,
            'reportable_type' => Persona::class,
            'reportable_id' => $persona->id,
            'reason_category' => 'other',
            'reporter_notes' => 'Flagged for review.',
            'report_status' => 'open',
        ]);

        $lockResponse = $this->actingAs($moderator)->postJson("/admin/content-reports/{$report->id}/moderate", [
            'action' => 'lock_persona',
            'resolution_notes' => 'Locked persona profile during investigation.',
        ]);

        $lockResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('persona_metadata', [
            'persona_id' => $persona->id,
            'attribute_key' => 'moderation_locked',
            'attribute_value' => '1',
        ]);

        $this->actingAs($visitor)
            ->get("/bio/{$persona->id}")
            ->assertForbidden();

        $this->actingAs($moderator)
            ->get("/bio/{$persona->id}")
            ->assertOk();
    }

    #[Test]
    public function reporter_closure_notification_omits_internal_resolution_notes(): void
    {
        Mail::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'notifications_email_enabled'],
            ['configuration_payload' => '1']
        );

        $reporter = User::factory()->member()->create();
        $author = User::factory()->member()->create();
        $moderator = User::factory()->webmaster()->create();

        $folio = $this->createPublishedFolio($author);

        $report = ContentReport::create([
            'reporter_user_id' => $reporter->id,
            'reportable_type' => Folio::class,
            'reportable_id' => $folio->id,
            'reason_category' => 'spam',
            'reporter_notes' => 'Spam link in folio.',
            'report_status' => 'open',
        ]);

        $secretInternalNote = 'CONFIDENTIAL_STAFF_NOTE_DO_NOT_LEAK_999';

        $response = $this->actingAs($moderator)->postJson("/admin/content-reports/{$report->id}/moderate", [
            'action' => 'quarantine',
            'resolution_notes' => $secretInternalNote,
            'notify_reporter' => true,
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('content_reports', [
            'id' => $report->id,
            'reporter_notified' => 1,
        ]);

        Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($reporter, $secretInternalNote): bool {
            $renderedContent = (string) ($mail->viewData['content'] ?? '');

            return $mail->hasTo($reporter->email)
                && str_contains($renderedContent, 'reviewed and resolved')
                && ! str_contains($renderedContent, $secretInternalNote);
        });
    }

    #[Test]
    public function standard_user_and_guest_cannot_moderate_a_content_report(): void
    {
        $member = User::factory()->member()->create();
        $author = User::factory()->member()->create();
        $folio = $this->createPublishedFolio($author);

        $report = ContentReport::create([
            'reporter_user_id' => $member->id,
            'reportable_type' => Folio::class,
            'reportable_id' => $folio->id,
            'reason_category' => 'spam',
            'reporter_notes' => 'Spam test.',
            'report_status' => 'open',
        ]);

        $this->actingAs($member)->postJson("/admin/content-reports/{$report->id}/moderate", [
            'action' => 'quarantine',
            'resolution_notes' => 'Unauthorised moderation attempt.',
        ])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson("/admin/content-reports/{$report->id}/moderate", [
            'action' => 'quarantine',
            'resolution_notes' => 'Guest moderation attempt.',
        ])->assertUnauthorized();
    }
}
