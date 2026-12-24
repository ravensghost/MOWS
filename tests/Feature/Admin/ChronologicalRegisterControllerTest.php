<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Assignment;
use App\Models\ChronologicalRegister;
use App\Models\Distinction;
use App\Models\Division;
use App\Models\Insignia;
use App\Models\InsigniaCatalogue;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hub-anchored Feature tests for Admin\ChronologicalRegisterController
 * (plus its /admin/chronological-registers/* invokable actions: PersonaStatusController,
 * PersonaTransferController, and InsigniaPromotionController)
 * <-> resources/views/admin/chronological_registers.blade.php,
 * covering status changes, transfers, promotions/demotions, in-place NPC adoption,
 * manual entries, distinction issuance/revocation/self-award guards, and 401/403/422 boundaries.
 */
class ChronologicalRegisterControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * Build a reusable Division + Assignment fixture.
     */
    private function createAssignmentFixture(string $divisionTitle, string $assignmentTitle): Assignment
    {
        $division = Division::create([
            'division_title' => $divisionTitle,
            'division_base_colour' => '#3B82F6FF',
            'division_sort_order' => 1,
            'is_visible' => true,
        ]);

        return Assignment::create([
            'division_id' => $division->id,
            'assignment_title' => $assignmentTitle,
            'assignment_synopsis' => 'Test duty assignment.',
            'maximum_occupants' => 2,
            'is_recruitment_open' => true,
            'assignment_sort_order' => 1,
            'is_visible' => true,
        ]);
    }

    /**
     * Build a reusable Insignia fixture within a catalogue.
     */
    private function createInsigniaFixture(InsigniaCatalogue $catalogue, string $title, string $abbr, int $sortOrder): Insignia
    {
        return Insignia::create([
            'insignia_catalogue_id' => $catalogue->id,
            'insignia_title' => $title,
            'abbreviated_title' => $abbr,
            'mid_layer_mode' => 'css',
            'top_layer_mode' => 'css',
            'insignia_sort_order' => $sortOrder,
            'is_visible' => true,
        ]);
    }

    #[Test]
    public function admin_can_view_the_chronological_registers_hub(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/chronological-registers')
            ->assertOk();
    }

    #[Test]
    public function admin_can_update_persona_status_and_log_chronological_register_and_audit_trail(): void
    {
        $admin = User::factory()->webmaster()->create();
        $player = User::factory()->member()->create();

        $persona = Persona::create([
            'user_id' => $player->id,
            'persona_mode' => 'PC',
            'persona_name' => 'Marcus Thorne',
            'persona_status' => 'active',
        ]);

        $response = $this->actingAs($admin)->postJson('/admin/chronological-registers/status-change', [
            'persona_id' => $persona->id,
            'persona_status' => 'loa',
            'chronicle_text' => 'Scheduled medical shore leave.',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.persona_status', 'loa');

        $this->assertDatabaseHas('personae', [
            'id' => $persona->id,
            'persona_status' => 'loa',
        ]);

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $persona->id,
            'user_id' => $player->id,
            'authorising_user_id' => $admin->id,
            'register_event_mode' => 'status_change',
            'scope_target' => 'BOTH',
            'chronicle_text' => 'Status changed to Leave of Absence (LOA). Reason: Scheduled medical shore leave.',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'persona.status_changed',
        ]);
    }

    #[Test]
    public function admin_can_transfer_a_persona_and_record_transfer_orders(): void
    {
        $admin = User::factory()->webmaster()->create();
        $player = User::factory()->member()->create();

        $oldAssignment = $this->createAssignmentFixture('Engineering', 'Warp Systems Specialist');
        $newAssignment = $this->createAssignmentFixture('Science', 'Chief Science Officer');

        $persona = Persona::create([
            'user_id' => $player->id,
            'assignment_id' => $oldAssignment->id,
            'persona_mode' => 'SC',
            'persona_name' => "T'Polis",
            'persona_status' => 'active',
        ]);

        $response = $this->actingAs($admin)->postJson('/admin/chronological-registers/transfer', [
            'persona_id' => $persona->id,
            'assignment_id' => $newAssignment->id,
            'chronicle_text' => 'Reassigned to lead astrometrics survey.',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.assignment_id', $newAssignment->id);

        $this->assertDatabaseHas('personae', [
            'id' => $persona->id,
            'assignment_id' => $newAssignment->id,
        ]);

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $persona->id,
            'user_id' => $player->id,
            'authorising_user_id' => $admin->id,
            'register_event_mode' => 'transfer',
            'scope_target' => 'IC',
            'chronicle_text' => 'Transferred to Chief Science Officer (Science). Orders: Reassigned to lead astrometrics survey.',
        ]);
    }

    #[Test]
    public function admin_can_promote_and_demote_a_persona_with_accurate_register_wording(): void
    {
        $admin = User::factory()->webmaster()->create();
        $player = User::factory()->member()->create();

        $catalogue = InsigniaCatalogue::create([
            'catalogue_title' => 'Promotion Test Ranks ' . uniqid(),
            'is_visible' => true,
        ]);
        $ensign = $this->createInsigniaFixture($catalogue, 'Ensign', 'ENS', 5);
        $captain = $this->createInsigniaFixture($catalogue, 'Captain', 'CAPT', 50);

        $persona = Persona::create([
            'user_id' => $player->id,
            'insignia_id' => $ensign->id,
            'persona_mode' => 'PC',
            'persona_name' => 'Sora Kael',
            'persona_status' => 'active',
        ]);

        // Upward promotion (sort_order 5 -> 50)
        $this->actingAs($admin)->postJson('/admin/chronological-registers/promotion', [
            'persona_id' => $persona->id,
            'insignia_id' => $captain->id,
            'chronicle_text' => 'Field commission during frontier crisis.',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.insignia_id', $captain->id);

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $persona->id,
            'register_event_mode' => 'promotion',
            'scope_target' => 'IC',
            'chronicle_text' => 'Promoted to Captain. Reason: Field commission during frontier crisis.',
        ]);

        // Downward demotion (sort_order 50 -> 5)
        $this->actingAs($admin)->postJson('/admin/chronological-registers/promotion', [
            'persona_id' => $persona->id,
            'insignia_id' => $ensign->id,
            'chronicle_text' => 'Voluntary return to junior rank.',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.insignia_id', $ensign->id);

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $persona->id,
            'register_event_mode' => 'promotion',
            'scope_target' => 'IC',
            'chronicle_text' => 'Demoted to Ensign. Reason: Voluntary return to junior rank.',
        ]);
    }

    #[Test]
    public function three_tier_npc_can_be_adopted_in_place_preserving_persona_id_and_register_history(): void
    {
        $admin = User::factory()->webmaster()->create();
        $adoptingPlayer = User::factory()->member()->create();
        $assignment = $this->createAssignmentFixture('Medical', 'Chief Medical Officer');

        $npc = Persona::create([
            'user_id' => null,
            'persona_mode' => 'NPC',
            'persona_name' => 'Dr. Julian Bashir',
            'persona_status' => 'active',
        ]);

        // Seed pre-adoption NPC service history
        $this->actingAs($admin)->postJson('/admin/chronological-registers/transfer', [
            'persona_id' => $npc->id,
            'assignment_id' => $assignment->id,
            'chronicle_text' => 'Assigned as acting station physician.',
        ])->assertOk();

        // Adopt NPC in-place into a player-owned PC without creating a duplicate record
        $npc->update([
            'user_id' => $adoptingPlayer->id,
            'persona_mode' => 'PC',
        ]);

        $fresh = $npc->fresh();
        $this->assertSame($adoptingPlayer->id, $fresh->user_id);
        $this->assertSame('PC', $fresh->persona_mode);
        $this->assertSame(1, ChronologicalRegister::where('persona_id', $npc->id)->count());
    }

    #[Test]
    public function admin_can_issue_update_and_revoke_register_entries_and_distinction_guards_are_enforced(): void
    {
        $admin = User::factory()->webmaster()->create();
        $player = User::factory()->member()->create();

        $playerPersona = Persona::create([
            'user_id' => $player->id,
            'persona_mode' => 'PC',
            'persona_name' => 'Commander Lyra',
            'persona_status' => 'active',
        ]);

        $adminPersona = Persona::create([
            'user_id' => $admin->id,
            'persona_mode' => 'PC',
            'persona_name' => 'Admin Self Persona',
            'persona_status' => 'active',
        ]);

        $distinctionResponse = $this->actingAs($admin)->postJson('/admin/distinctions', [
            'distinction_title' => 'Star of Valour',
            'distinction_description' => 'For conspicuous bravery.',
            'scope_target' => 'IC',
            'distinction_base_colour' => '#1a1a1a',
        ])->assertOk();

        $icDistinction = Distinction::findOrFail($distinctionResponse->json('data.id'));

        // Self-issuance to own persona is rejected with 422
        $this->actingAs($admin)->postJson('/admin/chronological-registers/distinction', [
            'persona_id' => $adminPersona->id,
            'distinction_id' => $icDistinction->id,
            'chronicle_text' => 'Attempted self-award.',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // IC-only distinction issued directly to a user without a persona is rejected with 422
        $this->actingAs($admin)->postJson('/admin/chronological-registers/distinction', [
            'user_id' => $player->id,
            'distinction_id' => $icDistinction->id,
            'chronicle_text' => 'Mismatched scope.',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Valid IC distinction issuance succeeds
        $awardResponse = $this->actingAs($admin)->postJson('/admin/chronological-registers/distinction', [
            'persona_id' => $playerPersona->id,
            'distinction_id' => $icDistinction->id,
            'chronicle_text' => 'Defended the frontier relay.',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $awardRecordId = (int) $awardResponse->json('data.id');

        // Manual entry creation + update + revocation
        $manualResponse = $this->actingAs($admin)->postJson('/admin/chronological-registers/manual-entry', [
            'persona_id' => $playerPersona->id,
            'scope_target' => 'IC',
            'chronicle_text' => 'Completed deep-space survival certification.',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $manualRecordId = (int) $manualResponse->json('data.id');

        $this->actingAs($admin)->putJson("/admin/chronological-registers/{$manualRecordId}", [
            'chronicle_text' => 'Completed deep-space survival certification with honours.',
            'scope_target' => 'BOTH',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('chronological_registers', [
            'id' => $manualRecordId,
            'scope_target' => 'BOTH',
            'chronicle_text' => 'Completed deep-space survival certification with honours.',
        ]);

        $this->actingAs($admin)->postJson("/admin/chronological-registers/{$awardRecordId}/remove", [
            'chronicle_text' => 'Issued to wrong stardate.',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $playerPersona->id,
            'distinction_id' => $icDistinction->id,
            'chronicle_text' => 'REVOKED: Issued to wrong stardate.',
        ]);
    }

    #[Test]
    public function register_lifecycle_endpoints_reject_invalid_payloads_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $persona = Persona::create([
            'persona_mode' => 'NPC',
            'persona_name' => 'Validation Target',
            'persona_status' => 'active',
        ]);

        $this->actingAs($admin)->postJson('/admin/chronological-registers/status-change', [
            'persona_id' => $persona->id,
            'persona_status' => 'invalid_status',
            'chronicle_text' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['persona_status', 'chronicle_text']);

        $this->actingAs($admin)->postJson('/admin/chronological-registers/transfer', [
            'persona_id' => $persona->id,
            'assignment_id' => 999999,
            'chronicle_text' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['assignment_id', 'chronicle_text']);

        $this->actingAs($admin)->postJson('/admin/chronological-registers/promotion', [
            'persona_id' => $persona->id,
            'insignia_id' => 999999,
            'chronicle_text' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['insignia_id', 'chronicle_text']);
    }

    #[Test]
    public function standard_user_and_guest_cannot_access_or_mutate_chronological_registers(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->get('/admin/chronological-registers')->assertForbidden();
        $this->actingAs($member)->postJson('/admin/chronological-registers/status-change', [])->assertForbidden();
        $this->actingAs($member)->postJson('/admin/chronological-registers/transfer', [])->assertForbidden();
        $this->actingAs($member)->postJson('/admin/chronological-registers/promotion', [])->assertForbidden();
        $this->actingAs($member)->postJson('/admin/chronological-registers/manual-entry', [])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/chronological-registers')->assertRedirect('/login');
        $this->postJson('/admin/chronological-registers/status-change', [])->assertUnauthorized();
        $this->postJson('/admin/chronological-registers/transfer', [])->assertUnauthorized();
        $this->postJson('/admin/chronological-registers/promotion', [])->assertUnauthorized();
        $this->postJson('/admin/chronological-registers/manual-entry', [])->assertUnauthorized();
    }
}