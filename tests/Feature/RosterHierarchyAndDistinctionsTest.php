<?php

namespace Tests\Feature;

use App\Models\Distinction;
use App\Models\Division;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Consolidated feature tests for Roster hierarchy (Divisions & Assignments),
 * Insignia catalogues, Distinctions, and ChronologicalRegister award issuance.
 */
class RosterHierarchyAndDistinctionsTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function admin_can_create_a_division_and_assignment(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/divisions', [
            'division_title' => 'Engineering',
            'division_description' => 'Maintains station technical systems and warp drives.',
            'division_base_colour' => '#10b981',
            'division_sort_order' => 2,
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('divisions', [
            'division_title' => 'Engineering',
            'division_base_colour' => '#10b981',
        ]);

        $division = Division::where('division_title', 'Engineering')->firstOrFail();

        $assignmentResponse = $this->actingAs($admin)->postJson("/admin/assignments/divisions/{$division->id}", [
            'assignment_title' => 'Chief Engineer',
            'maximum_occupants' => 1,
            'is_recruitment_open' => true,
        ]);

        $assignmentResponse->assertOk();

        $this->assertDatabaseHas('assignments', [
            'division_id' => $division->id,
            'assignment_title' => 'Chief Engineer',
            'maximum_occupants' => 1,
            'is_recruitment_open' => 1,
        ]);
    }

    #[Test]
    public function admin_can_create_an_insignia_catalogue(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/insignia/catalogues', [
            'catalogue_title' => 'Starfleet Command Insignia',
            'is_visible' => true,
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('insignia_catalogues', [
            'catalogue_title' => 'Starfleet Command Insignia',
            'is_visible' => 1,
        ]);
    }

    #[Test]
    public function admin_can_create_and_issue_a_distinction_to_a_persona(): void
    {
        $admin = User::factory()->webmaster()->create();
        $personaOwner = User::factory()->member()->create();

        $persona = Persona::create([
            'user_id' => $personaOwner->id,
            'persona_name' => 'Distinction Recipient',
            'persona_status' => 'active',
        ]);

        $distinctionResponse = $this->actingAs($admin)->postJson('/admin/distinctions', [
            'distinction_title' => 'Medal of Valor',
            'distinction_description' => 'For outstanding bravery.',
            'scope_target' => 'IC',
            'distinction_base_colour' => '#1a1a1a',
        ]);

        $distinctionResponse->assertOk();
        $distinction = Distinction::findOrFail($distinctionResponse->json('data.id'));

        $response = $this->actingAs($admin)->postJson('/admin/chronological-registers/distinction', [
            'persona_id' => $persona->id,
            'distinction_id' => $distinction->id,
            'chronicle_text' => 'For outstanding bravery in the line of duty.',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $persona->id,
            'distinction_id' => $distinction->id,
            'register_event_mode' => 'award',
            'chronicle_text' => 'For outstanding bravery in the line of duty.',
        ]);
    }

    #[Test]
    public function standard_user_cannot_manage_divisions_insignia_or_distinctions(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/admin/divisions', [
            'division_title' => 'Unauthorised Division',
            'division_base_colour' => '#000000',
        ])->assertForbidden();

        $this->actingAs($member)->postJson('/admin/insignia/catalogues', [
            'catalogue_title' => 'Unauthorised Catalogue',
            'is_visible' => true,
        ])->assertForbidden();

        $this->actingAs($member)->postJson('/admin/distinctions', [
            'distinction_title' => 'Unauthorised Distinction',
            'scope_target' => 'IC',
            'distinction_base_colour' => '#000000',
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_manage_divisions_insignia_or_distinctions(): void
    {
        $this->postJson('/admin/divisions', [
            'division_title' => 'Guest Division',
        ])->assertUnauthorized();

        $this->postJson('/admin/insignia/catalogues', [
            'catalogue_title' => 'Guest Catalogue',
        ])->assertUnauthorized();

        $this->postJson('/admin/distinctions', [
            'distinction_title' => 'Guest Distinction',
        ])->assertUnauthorized();
    }
}
