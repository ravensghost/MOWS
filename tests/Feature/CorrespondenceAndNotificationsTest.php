<?php

namespace Tests\Feature;

use App\Mail\MowsNotificationMail;
use App\Models\Configuration;
use App\Models\CorrespondenceThread;
use App\Models\Persona;
use App\Models\PublicationState;
use App\Models\Shelf;
use App\Models\User;
use App\Models\UserAttribute;
use App\Models\Volume;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Consolidated feature tests for Correspondence (private messaging), participant
 * security guards, and multi-channel Discord/Email notification dispatching.
 */
class CorrespondenceAndNotificationsTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function user_can_start_correspondence_and_reply_to_thread(): void
    {
        Http::fake();
        Mail::fake();

        $sender = User::factory()->member()->create();
        $recipient = User::factory()->member()->create();

        $response = $this->actingAs($sender)->postJson('/correspondence/new', [
            'thread_mode' => 'OOC',
            'recipients' => [$recipient->id],
            'thread_title' => 'Classified Briefing',
            'correspondence_text' => 'Meet me in sector four.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.thread_title', 'Classified Briefing');

        $thread = CorrespondenceThread::where('thread_title', 'Classified Briefing')->firstOrFail();

        $this->assertDatabaseHas('correspondence_threads', [
            'id' => $thread->id,
            'thread_mode' => 'OOC',
        ]);
        $this->assertDatabaseHas('correspondence_entries', [
            'correspondence_thread_id' => $thread->id,
            'user_id' => $sender->id,
            'correspondence_text' => 'Meet me in sector four.',
        ]);
        $this->assertDatabaseHas('correspondence_participants', [
            'correspondence_thread_id' => $thread->id,
            'user_id' => $recipient->id,
        ]);

        $replyResponse = $this->actingAs($recipient)->postJson("/correspondence/{$thread->id}/reply", [
            'correspondence_text' => 'Acknowledged, on my way.',
        ]);

        $replyResponse->assertOk();

        $this->assertDatabaseHas('correspondence_entries', [
            'correspondence_thread_id' => $thread->id,
            'user_id' => $recipient->id,
            'correspondence_text' => 'Acknowledged, on my way.',
        ]);
    }

    #[Test]
    public function non_participant_cannot_reply_to_private_correspondence_thread(): void
    {
        Http::fake();
        Mail::fake();

        $sender = User::factory()->member()->create();
        $recipient = User::factory()->member()->create();
        $outsider = User::factory()->member()->create();

        $this->actingAs($sender)->postJson('/correspondence/new', [
            'thread_mode' => 'OOC',
            'recipients' => [$recipient->id],
            'thread_title' => 'Private Thread',
            'correspondence_text' => 'Eyes only.',
        ])->assertOk();

        $thread = CorrespondenceThread::where('thread_title', 'Private Thread')->firstOrFail();

        $this->actingAs($outsider)->postJson("/correspondence/{$thread->id}/reply", [
            'correspondence_text' => 'Unauthorised reply.',
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_start_correspondence(): void
    {
        $recipient = User::factory()->member()->create();

        $this->postJson('/correspondence/new', [
            'thread_mode' => 'OOC',
            'recipients' => [$recipient->id],
            'thread_title' => 'Guest Attempt',
            'correspondence_text' => 'Should be blocked.',
        ])->assertUnauthorized();
    }

    #[Test]
    public function correspondence_dispatches_email_and_discord_mention_when_enabled(): void
    {
        Http::fake();
        Mail::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'notifications_discord_enabled'],
            ['configuration_payload' => '1']
        );
        Configuration::updateOrCreate(
            ['configuration_token' => 'notifications_email_enabled'],
            ['configuration_payload' => '1']
        );
        Configuration::updateOrCreate(
            ['configuration_token' => 'discord_webhook_alerts'],
            ['configuration_payload' => 'https://discord.com/api/webhooks/test/alerts']
        );

        $sender = User::factory()->member()->create();
        $recipient = User::factory()->member()->create();
        UserAttribute::updateOrCreate(
            ['user_id' => $recipient->id, 'attribute_key' => 'discord_id'],
            ['attribute_value' => '987654321012345678']
        );

        $response = $this->actingAs($sender)->postJson('/correspondence/new', [
            'thread_mode' => 'OOC',
            'recipients' => [$recipient->id],
            'thread_title' => 'Urgent Briefing',
            'correspondence_text' => 'Please review the attached manifest.',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        Mail::assertSent(MowsNotificationMail::class, function ($mail) use ($recipient): bool {
            return $mail->hasTo($recipient->email);
        });

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'discord.com/api/webhooks/test/alerts')
                && str_contains((string) ($request['content'] ?? ''), '<@987654321012345678>');
        });
    }

    #[Test]
    public function kill_switches_suppress_external_notifications_when_disabled(): void
    {
        Http::fake();
        Mail::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'notifications_discord_enabled'],
            ['configuration_payload' => '0']
        );
        Configuration::updateOrCreate(
            ['configuration_token' => 'notifications_email_enabled'],
            ['configuration_payload' => '0']
        );

        $sender = User::factory()->member()->create();
        $recipient = User::factory()->member()->create();

        $response = $this->actingAs($sender)->postJson('/correspondence/new', [
            'thread_mode' => 'OOC',
            'recipients' => [$recipient->id],
            'thread_title' => 'Silent Briefing',
            'correspondence_text' => 'No external pings should fire.',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('correspondence_threads', [
            'thread_title' => 'Silent Briefing',
            'thread_mode' => 'OOC',
        ]);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    #[Test]
    public function publishing_a_folio_dispatches_the_chapters_webhook(): void
    {
        Http::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'notifications_discord_enabled'],
            ['configuration_payload' => '1']
        );
        Configuration::updateOrCreate(
            ['configuration_token' => 'discord_webhook_chapters'],
            ['configuration_payload' => 'https://discord.com/api/webhooks/test/chapters']
        );

        $author = User::factory()->member()->create();
        $persona = Persona::create([
            'user_id' => $author->id,
            'persona_name' => 'Commander Vanguard',
            'persona_status' => 'active',
        ]);
        $shelf = Shelf::create([
            'shelf_title' => 'Test Shelf',
            'shelf_sort_order' => 1,
        ]);
        $publicationState = PublicationState::firstOrCreate(
            ['state_token' => 'active'],
            [
                'state_title' => 'Active',
                'state_sort_order' => 1,
            ]
        );
        $volume = Volume::create([
            'shelf_id' => $shelf->id,
            'publication_state_id' => $publicationState->id,
            'volume_title' => 'Test Volume',
            'volume_sort_order' => 1,
        ]);

        $response = $this->actingAs($author)->postJson('/folios', [
            'volume_id' => $volume->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'ic_day' => 1,
            'ic_time' => '0800',
            'scene_location' => 'Observation Lounge',
            'content_tier_l' => 1,
            'content_tier_s' => 1,
            'content_tier_v' => 1,
            'folio_text' => '<p>Initial exploration log.</p>',
            'folio_status' => 'published',
        ]);

        $response->assertOk();

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'discord.com/api/webhooks/test/chapters');
        });
    }
}
