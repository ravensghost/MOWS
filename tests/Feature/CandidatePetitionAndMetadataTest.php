<?php

namespace Tests\Feature;

use App\Models\CandidatePetition;
use App\Models\Metadata;
use App\Models\PetitionEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Consolidated feature tests for dynamic Metadata forms and the end-to-end
 * Candidate Petition submission, approval, and rejection lifecycle.
 */
class CandidatePetitionAndMetadataTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function admin_can_create_custom_metadata_form(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/metadata', [
            'metadata_title' => 'Transfer Request Form',
            'is_visible' => true,
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('metadata', [
            'metadata_title' => 'Transfer Request Form',
            'metadata_mode' => 'custom_form',
            'meta_mode' => 'form',
            'is_visible' => 1,
        ]);
    }

    #[Test]
    public function standard_user_cannot_create_custom_metadata_form(): void
    {
        $member = User::factory()->member()->create();

        $response = $this->actingAs($member)->postJson('/admin/metadata', [
            'metadata_title' => 'Unauthorised Form',
            'is_visible' => true,
        ]);

        $response->assertForbidden();
    }

    #[Test]
    public function user_can_submit_candidate_petition_and_save_metadata_answers(): void
    {
        $user = User::factory()->member()->create();

        $nameField = Metadata::updateOrCreate(['id' => 1], [
            'metadata_title' => 'Persona Name',
            'metadata_mode' => 'text',
            'meta_mode' => 'application',
            'linked_metadata' => '25',
            'metadata_sort_order' => 1,
        ]);
        $heritageField = Metadata::create([
            'metadata_title' => 'Heritage',
            'metadata_mode' => 'text',
            'meta_mode' => 'application',
            'linked_metadata' => '25',
            'metadata_sort_order' => 2,
        ]);

        $response = $this->actingAs($user)->postJson('/form/submit/application', [
            'field_1' => 'Ensign Commander Test',
            'field_' . $heritageField->id => 'Vulcan',
            'age_confirmed' => true,
            'terms_accepted' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.proposed_persona_name', 'Ensign Commander Test');

        $petition = CandidatePetition::where('user_id', $user->id)->latest('id')->firstOrFail();

        $this->assertDatabaseHas('candidate_petitions', [
            'id' => $petition->id,
            'proposed_persona_name' => 'Ensign Commander Test',
            'petition_status' => 'Pending',
        ]);

        $this->assertSame(
            'Ensign Commander Test',
            PetitionEntry::where('candidate_petition_id', $petition->id)
                ->where('metadata_id', $nameField->id)
                ->value('petition_answer')
        );
        $this->assertSame(
            'Vulcan',
            PetitionEntry::where('candidate_petition_id', $petition->id)
                ->where('metadata_id', $heritageField->id)
                ->value('petition_answer')
        );
    }

    #[Test]
    public function admin_can_approve_candidate_petition_and_create_active_persona(): void
    {
        $admin = User::factory()->webmaster()->create();
        $applicant = User::factory()->member()->create();

        $petition = CandidatePetition::create([
            'user_id' => $applicant->id,
            'proposed_persona_name' => 'Lieutenant Test',
            'petition_status' => 'Pending',
            'lodged_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/admin/candidate-petitions/{$petition->id}/approve");

        $response->assertOk();

        $this->assertDatabaseHas('candidate_petitions', [
            'id' => $petition->id,
            'petition_status' => 'Approved',
        ]);

        $this->assertDatabaseHas('personae', [
            'user_id' => $applicant->id,
            'persona_name' => 'Lieutenant Test',
            'persona_status' => 'active',
        ]);
    }

    #[Test]
    public function admin_cannot_approve_a_petition_that_is_not_pending(): void
    {
        $admin = User::factory()->webmaster()->create();
        $applicant = User::factory()->member()->create();

        $petition = CandidatePetition::create([
            'user_id' => $applicant->id,
            'proposed_persona_name' => 'Already Approved Persona',
            'petition_status' => 'Approved',
            'lodged_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/admin/candidate-petitions/{$petition->id}/approve");

        $response->assertStatus(422);
    }

    #[Test]
    public function admin_can_reject_pending_candidate_petition(): void
    {
        $admin = User::factory()->webmaster()->create();
        $applicant = User::factory()->member()->create();

        $petition = CandidatePetition::create([
            'user_id' => $applicant->id,
            'proposed_persona_name' => 'Rejected Candidate',
            'petition_status' => 'Pending',
            'lodged_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/admin/candidate-petitions/{$petition->id}/reject");

        $response->assertOk();

        $this->assertDatabaseHas('candidate_petitions', [
            'id' => $petition->id,
            'petition_status' => 'Rejected',
        ]);
    }

    #[Test]
    public function standard_user_cannot_approve_a_candidate_petition(): void
    {
        $member = User::factory()->member()->create();
        $applicant = User::factory()->member()->create();

        $petition = CandidatePetition::create([
            'user_id' => $applicant->id,
            'proposed_persona_name' => 'Protected Candidate',
            'petition_status' => 'Pending',
            'lodged_at' => now(),
        ]);

        $response = $this->actingAs($member)
            ->postJson("/admin/candidate-petitions/{$petition->id}/approve");

        $response->assertForbidden();
    }
}