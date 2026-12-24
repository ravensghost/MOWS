<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Assignment;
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
 * 1:1 Feature tests for Admin\PersonaAssignmentController
 * (POST /admin/candidate-petitions/personae/{id}/reassign),
 * covering combined assignment & insignia reassignment, automatic promotion/demotion
 * and transfer ChronologicalRegister entries, and 401/403/422 clearance guards.
 */
class PersonaAssignmentControllerTest extends TestCase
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
    public function admin_can_reassign_persona_assignment_and_insignia_and_log_both_register_entries(): void
    {
        $admin = User::factory()->webmaster()->create();
        $player = User::factory()->member()->create();

        $oldAssignment = $this->createAssignmentFixture('Operations', 'Operations Officer');
        $newAssignment = $this->createAssignmentFixture('Command', 'Executive Officer');

        $catalogue = InsigniaCatalogue::create([
            'catalogue_title' => 'Fleet Ranks ' . uniqid(),
            'is_visible' => true,
        ]);
        $lieutenant = $this->createInsigniaFixture($catalogue, 'Lieutenant', 'LT', 10);
        $commander = $this->createInsigniaFixture($catalogue, 'Commander', 'CMDR', 20);

        $persona = Persona::create([
            'user_id' => $player->id,
            'assignment_id' => $oldAssignment->id,
            'insignia_id' => $lieutenant->id,
            'persona_mode' => 'PC',
            'persona_name' => 'Elena Vance',
            'persona_status' => 'active',
        ]);

        $response = $this->actingAs($admin)->postJson("/admin/candidate-petitions/personae/{$persona->id}/reassign", [
            'assignment_id' => $newAssignment->id,
            'insignia_id' => $commander->id,
            'reason' => 'Meritorious command performance',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.assignment_id', $newAssignment->id)
            ->assertJsonPath('data.insignia_id', $commander->id);

        $this->assertDatabaseHas('personae', [
            'id' => $persona->id,
            'assignment_id' => $newAssignment->id,
            'insignia_id' => $commander->id,
        ]);

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $persona->id,
            'user_id' => $player->id,
            'authorising_user_id' => $admin->id,
            'register_event_mode' => 'promotion',
            'scope_target' => 'IC',
            'chronicle_text' => 'Promoted to Commander. Reason: Meritorious command performance',
        ]);

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $persona->id,
            'user_id' => $player->id,
            'authorising_user_id' => $admin->id,
            'register_event_mode' => 'transfer',
            'scope_target' => 'IC',
            'chronicle_text' => 'Transferred from Operations Officer (Operations) to Executive Officer (Command). Reason: Meritorious command performance',
        ]);
    }

    #[Test]
    public function reassign_rejects_nonexistent_assignment_or_insignia_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $persona = Persona::create([
            'persona_mode' => 'NPC',
            'persona_name' => 'Validation Target',
            'persona_status' => 'active',
        ]);

        $this->actingAs($admin)->postJson("/admin/candidate-petitions/personae/{$persona->id}/reassign", [
            'assignment_id' => 999999,
            'insignia_id' => 999999,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['assignment_id', 'insignia_id']);
    }

    #[Test]
    public function standard_user_and_guest_cannot_reassign_a_persona(): void
    {
        $member = User::factory()->member()->create();

        $persona = Persona::create([
            'user_id' => $member->id,
            'persona_mode' => 'PC',
            'persona_name' => 'Protected Persona',
            'persona_status' => 'active',
        ]);

        $this->actingAs($member)
            ->postJson("/admin/candidate-petitions/personae/{$persona->id}/reassign", [])
            ->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson("/admin/candidate-petitions/personae/{$persona->id}/reassign", [])
            ->assertUnauthorized();
    }
}