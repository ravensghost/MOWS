<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\AuthorLedger;
use App\Models\ChronologicalRegister;
use App\Models\CorrespondenceEntry;
use App\Models\CorrespondenceParticipant;
use App\Models\CorrespondenceThread;
use App\Models\Division;
use App\Models\Folio;
use App\Models\Persona;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Feature tests for GDPR self-service account erasure, PII scrubbing,
 * nullOnDelete() content preservation, and departed/NPC Persona handoff.
 */
class GdprAccountDeletionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function member_can_erase_account_scrubbing_pii_preserving_content_and_transitioning_personae(): void
    {
        $password = 'CorrectHorseBatteryStaple!99';

        $member = User::factory()->create([
            'name' => 'Departing Writer',
            'email' => 'departing.writer@example.test',
            'password' => Hash::make($password),
        ]);
        $member->setAttr('discord_id', '998877665544332211');
        $member->setAttr('twitter_handle', 'departing_handle');
        $member->setAttr('oauth_discord_token', 'secret-oauth-token');

        $coWriter = User::factory()->create([
            'name' => 'Remaining Co-Writer',
            'email' => 'remaining.cowriter@example.test',
        ]);

        // Seed a password reset token for the departing member
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $member->email],
            ['token' => 'reset-token-hash', 'created_at' => now()]
        );

        // Seed Division, Assignment, living Persona, and honoured_dead Persona
        $division = Division::create([
            'division_title' => 'Operations',
            'division_base_colour' => '#3B82F6FF',
            'division_sort_order' => 1,
            'is_visible' => true,
        ]);

        $assignment = Assignment::create([
            'division_id' => $division->id,
            'assignment_title' => 'Chief Operations Officer',
            'maximum_occupants' => 1,
            'is_recruitment_open' => true,
            'assignment_sort_order' => 1,
            'is_visible' => true,
        ]);

        $livingPersona = Persona::create([
            'user_id' => $member->id,
            'assignment_id' => $assignment->id,
            'persona_mode' => 'PC',
            'persona_name' => 'Commander Aria Vance',
            'persona_status' => 'active',
        ]);

        $memorialPersona = Persona::create([
            'user_id' => $member->id,
            'assignment_id' => null,
            'persona_mode' => 'SC',
            'persona_name' => 'Lieutenant Fallen Hero',
            'persona_status' => 'honoured_dead',
        ]);

        // Seed Shelf, Volume, co-written Folio (locked by departing member), and AuthorLedger
        $shelf = Shelf::create([
            'shelf_title' => 'Archive Shelf',
            'shelf_sort_order' => 1,
        ]);

        $volume = Volume::create([
            'shelf_id' => $shelf->id,
            'volume_title' => 'Collaborative Arc',
            'volume_sort_order' => 1,
        ]);

        $folio = Folio::create([
            'volume_id' => $volume->id,
            'user_id' => $member->id,
            'active_persona_id' => $livingPersona->id,
            'folio_mode' => 'mission',
            'ic_day' => 1,
            'ic_time' => '0900',
            'scene_location' => 'Main Bridge',
            'content_tier_l' => 0,
            'content_tier_s' => 0,
            'content_tier_v' => 0,
            'folio_text' => '<p>Shared narrative entry that must survive member erasure.</p>',
            'folio_status' => 'published',
            'locked_by_user_id' => $member->id,
            'locked_at' => now(),
        ]);

        $ledger = AuthorLedger::create([
            'folio_id' => $folio->id,
            'user_id' => $member->id,
            'contribution_word_count' => 420,
        ]);

        // Seed shared Correspondence thread and entry
        $thread = CorrespondenceThread::create([
            'thread_mode' => 'OOC',
            'thread_title' => 'Plotting Thread',
        ]);

        CorrespondenceParticipant::create([
            'correspondence_thread_id' => $thread->id,
            'user_id' => $member->id,
        ]);

        CorrespondenceParticipant::create([
            'correspondence_thread_id' => $thread->id,
            'user_id' => $coWriter->id,
        ]);

        $correspondenceEntry = CorrespondenceEntry::create([
            'correspondence_thread_id' => $thread->id,
            'user_id' => $member->id,
            'correspondence_text' => '<p>Co-writing plotting notes.</p>',
        ]);

        $memberId = $member->id;

        // Execute GDPR self-service account deletion via AJAX
        $response = $this->actingAs($member)->deleteJson(route('profile.destroy'), [
            'password' => $password,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.erased_user_id', $memberId)
            ->assertJsonPath('data.transitioned_personae', 2)
            ->assertJsonPath('redirect', url('/'));

        // 1. User, user_attributes, password_reset_tokens, and participant link are scrubbed
        $this->assertDatabaseMissing('users', ['id' => $memberId]);
        $this->assertDatabaseMissing('user_attributes', ['user_id' => $memberId]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'departing.writer@example.test']);
        $this->assertDatabaseMissing('correspondence_participants', ['user_id' => $memberId]);

        // 2. Co-written Folio, AuthorLedger, and CorrespondenceEntry are preserved with user_id = null
        $folio->refresh();
        $this->assertNull($folio->user_id);
        $this->assertNull($folio->locked_by_user_id);
        $this->assertNull($folio->locked_at);

        $this->assertDatabaseHas('author_ledgers', [
            'id' => $ledger->id,
            'folio_id' => $folio->id,
            'user_id' => null,
            'contribution_word_count' => 420,
        ]);

        $this->assertDatabaseHas('correspondence_entries', [
            'id' => $correspondenceEntry->id,
            'correspondence_thread_id' => $thread->id,
            'user_id' => null,
        ]);

        // 3. Living Persona transitioned to unowned active NPC with vacated assignment + register log
        $livingPersona->refresh();
        $this->assertNull($livingPersona->user_id);
        $this->assertSame('NPC', $livingPersona->persona_mode);
        $this->assertSame('active', $livingPersona->persona_status);
        $this->assertNull($livingPersona->assignment_id);

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $livingPersona->id,
            'user_id' => null,
            'register_event_mode' => 'status_change',
        ]);

        // 4. Memorial Persona kept honoured_dead status while detaching user_id
        $memorialPersona->refresh();
        $this->assertNull($memorialPersona->user_id);
        $this->assertSame('NPC', $memorialPersona->persona_mode);
        $this->assertSame('honoured_dead', $memorialPersona->persona_status);

        // 5. Zero-PII audit trail entry recorded (no email or name leaked)
        $auditEntry = AuditLog::where('action', 'user.gdpr_erased')->latest('id')->first();
        $this->assertNotNull($auditEntry);
        $this->assertStringNotContainsString('departing.writer@example.test', (string) $auditEntry->summary);
        $this->assertStringNotContainsString('Departing Writer', (string) $auditEntry->summary);
    }

    #[Test]
    public function sole_webmaster_cannot_self_delete_account(): void
    {
        $password = 'WebmasterSecret!42';
        $webmasterRole = Role::firstOrCreate(['name' => 'webmaster', 'guard_name' => 'web']);

        // Ensure only our test Webmaster holds the role inside this transaction
        DB::table('model_has_roles')->where('role_id', $webmasterRole->id)->delete();

        $webmaster = User::factory()->create([
            'password' => Hash::make($password),
        ]);
        $webmaster->syncRoles([$webmasterRole]);

        $this->actingAs($webmaster)
            ->deleteJson(route('profile.destroy'), ['password' => $password])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('users', ['id' => $webmaster->id]);
    }

    #[Test]
    public function wrong_password_returns_422_and_preserves_account(): void
    {
        $member = User::factory()->create([
            'password' => Hash::make('RealPassword!123'),
        ]);

        $this->actingAs($member)
            ->deleteJson(route('profile.destroy'), ['password' => 'WrongPassword!'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseHas('users', ['id' => $member->id]);
    }

    #[Test]
    public function guest_cannot_delete_account_and_receives_401(): void
    {
        $this->deleteJson(route('profile.destroy'), ['password' => 'RealPassword!123'])
            ->assertUnauthorized();
    }
}