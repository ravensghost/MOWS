<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\LockPingMail;
use App\Models\Configuration;
use App\Models\EncyclopediaCodex;
use App\Models\Folio;
use App\Models\User;
use App\Models\Volume;
use App\Services\EditLockService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for the shared Blank Core HasEditLock trait and EditLockService
 * across both Folios and Encyclopedia Codex articles.
 */
class EditLockServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function folio_edit_lock_blocks_other_users_until_ttl_expires_and_preserves_updated_at(): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => EditLockService::CONFIG_TOKEN_TTL],
            ['configuration_payload' => '15']
        );
        Cache::forget('configurations_global');

        $author = User::factory()->create();
        $coWriter = User::factory()->create();
        $coWriter->givePermissionTo('edit_folio');

        $volume = Volume::create([
            'volume_title' => 'Test Lock Volume',
            'ic_day'       => 1,
            'ic_time'      => '0800',
        ]);

        $folio = Folio::create([
            'volume_id'       => $volume->id,
            'user_id'         => $author->id,
            'folio_mode'      => 'mission',
            'ic_day'          => 1,
            'ic_time'         => '0900',
            'scene_location'  => 'Main Bridge',
            'folio_text'      => '<p>Initial draft</p>',
            'folio_status'    => 'draft',
            'content_tier_l'  => 0,
            'content_tier_s'  => 0,
            'content_tier_v'  => 0,
        ]);

        $originalUpdatedAt = $folio->updated_at?->toIso8601String();

        // Author acquires the lock
        $this->actingAs($author)
            ->postJson("/folios/{$folio->id}/lock")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.is_locked', true)
            ->assertJsonPath('data.locked_by_user_id', $author->id)
            ->assertJsonPath('data.ttl_minutes', 15);

        $folio->refresh();
        $this->assertSame($originalUpdatedAt, $folio->updated_at?->toIso8601String());

        // Second writer is blocked with HTTP 423 while lock is active
        $this->actingAs($coWriter)
            ->postJson("/folios/{$folio->id}/lock")
            ->assertStatus(423)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.locked_by_user_id', $author->id);

        // Expire the lock beyond the 15-minute TTL
        $folio->timestamps = false;
        $folio->forceFill(['locked_at' => now()->subMinutes(16)])->saveQuietly();
        $folio->timestamps = true;

        // Second writer can now take over the expired lock
        $this->actingAs($coWriter)
            ->postJson("/folios/{$folio->id}/lock")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.locked_by_user_id', $coWriter->id);
    }

    #[Test]
    public function folio_autosave_refreshes_lock_heartbeat_for_holder_and_blocks_others(): void
    {
        $author = User::factory()->create();
        $otherWriter = User::factory()->create();
        $otherWriter->givePermissionTo('edit_folio');

        $volume = Volume::create([
            'volume_title' => 'Autosave Volume',
            'ic_day'       => 1,
            'ic_time'      => '0800',
        ]);

        $folio = Folio::create([
            'volume_id'         => $volume->id,
            'user_id'           => $author->id,
            'folio_mode'        => 'mission',
            'ic_day'            => 1,
            'ic_time'           => '0900',
            'scene_location'    => 'Observation Lounge',
            'folio_text'        => '<p>Start</p>',
            'folio_status'      => 'draft',
            'locked_by_user_id' => $author->id,
            'locked_at'         => now()->subMinutes(5),
        ]);

        $oldLockedAt = $folio->locked_at->copy();

        // Other writer cannot auto-save while author holds the lock
        $this->actingAs($otherWriter)
            ->postJson("/folios/{$folio->id}/autosave", [
                'volume_id'  => $volume->id,
                'folio_text' => '<p>Conflicting edit</p>',
            ])
            ->assertStatus(423)
            ->assertJsonPath('status', 'error');

        // Author's auto-save succeeds and refreshes locked_at heartbeat
        $this->actingAs($author)
            ->postJson("/folios/{$folio->id}/autosave", [
                'volume_id'  => $volume->id,
                'folio_text' => '<p>Updated draft</p>',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $folio->refresh();
        $this->assertTrue($folio->locked_at->greaterThan($oldLockedAt));
    }

    #[Test]
    public function encyclopedia_codex_supports_lock_heartbeat_force_unlock_audit_and_ping_mail(): void
    {
        Mail::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'notifications_email_enabled'],
            ['configuration_payload' => '1']
        );
        Cache::forget('configurations_global');

        $editorOne = User::factory()->create();
        $editorOne->assignRole('webmaster');

        $editorTwo = User::factory()->create();
        $editorTwo->assignRole('webmaster');

        $article = EncyclopediaCodex::create([
            'article_title'      => 'Quantum Slipstream Drive',
            'article_url'        => 'quantum-slipstream-drive',
            'article_category'   => 'Technology',
            'article_text'       => '<p>Canonical lore.</p>',
            'is_visible'         => true,
            'created_by_user_id' => $editorOne->id,
        ]);

        // Editor 1 acquires lock
        $this->actingAs($editorOne)
            ->postJson("/admin/encyclopedia-codex/{$article->id}/lock")
            ->assertOk()
            ->assertJsonPath('data.locked_by_user_id', $editorOne->id);

        // Editor 2 cannot update while locked
        $this->actingAs($editorTwo)
            ->putJson("/admin/encyclopedia-codex/{$article->id}", [
                'article_title'    => 'Quantum Slipstream Drive',
                'article_category' => 'Technology',
                'article_text'     => '<p>Blocked edit.</p>',
            ])
            ->assertStatus(423)
            ->assertJsonPath('status', 'error');

        // Editor 2 pings Editor 1 via LockPingMail
        $this->actingAs($editorTwo)
            ->postJson("/admin/encyclopedia-codex/{$article->id}/ping")
            ->assertOk()
            ->assertJsonPath('data.notified_user_id', $editorOne->id);

        Mail::assertSent(LockPingMail::class, function (LockPingMail $mail) use ($article, $editorOne): bool {
            return $mail->hasTo($editorOne->email)
                && $mail->lockable->is($article);
        });

        // Editor 2 force-unlocks and an AuditLog record is written
        $this->actingAs($editorTwo)
            ->postJson("/admin/encyclopedia-codex/{$article->id}/force-unlock", [
                'reason' => 'Editor went offline mid-session.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.previous_holder_id', $editorOne->id)
            ->assertJsonPath('data.lock.is_locked', false);

        $this->assertDatabaseHas('audit_logs', [
            'user_id'   => $editorTwo->id,
            'action'    => 'edit_lock.force_unlocked',
            'target_id' => $article->id,
        ]);
    }

    #[Test]
    public function standard_member_cannot_force_unlock_folio_and_ttl_config_is_clamped(): void
    {
        $member = User::factory()->create();
        $webmaster = User::factory()->create();
        $webmaster->assignRole('webmaster');

        $volume = Volume::create([
            'volume_title' => 'Guard Volume',
            'ic_day'       => 1,
            'ic_time'      => '0800',
        ]);

        $folio = Folio::create([
            'volume_id'       => $volume->id,
            'user_id'         => $member->id,
            'folio_mode'      => 'mission',
            'ic_day'          => 1,
            'ic_time'         => '0900',
            'scene_location'  => 'Engineering',
            'folio_text'      => '<p>Draft</p>',
            'folio_status'    => 'draft',
        ]);

        $this->actingAs($member)
            ->postJson("/folios/{$folio->id}/force-unlock")
            ->assertForbidden();

        // Clamping above max (120)
        $this->actingAs($webmaster)
            ->postJson('/admin/configurations/update', [
                'configuration_token'   => EditLockService::CONFIG_TOKEN_TTL,
                'configuration_payload' => '999',
            ])
            ->assertOk();

        $this->assertSame(
            '120',
            Configuration::where('configuration_token', EditLockService::CONFIG_TOKEN_TTL)->value('configuration_payload')
        );
    }
}