<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\CandidatePetition;
use App\Models\Metadata;
use App\Models\PetitionEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\CandidatePetitionController
 * <-> resources/views/admin/candidate_petitions.blade.php,
 * covering end-to-end Candidate Petition submission & metadata answer persistence,
 * approval with active Persona provisioning, non-pending 422 guards, rejection,
 * and 401/403 clearance boundaries.
 */
class CandidatePetitionControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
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

        $this->actingAs($admin)
            ->postJson("/admin/candidate-petitions/{$petition->id}/approve")
            ->assertStatus(422);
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
    public function standard_user_and_guest_cannot_approve_or_reject_a_candidate_petition(): void
    {
        $member = User::factory()->member()->create();
        $applicant = User::factory()->member()->create();

        $petition = CandidatePetition::create([
            'user_id' => $applicant->id,
            'proposed_persona_name' => 'Protected Candidate',
            'petition_status' => 'Pending',
            'lodged_at' => now(),
        ]);

        $this->actingAs($member)
            ->postJson("/admin/candidate-petitions/{$petition->id}/approve")
            ->assertForbidden();

        $this->actingAs($member)
            ->postJson("/admin/candidate-petitions/{$petition->id}/reject")
            ->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson("/admin/candidate-petitions/{$petition->id}/approve")
            ->assertUnauthorized();

        $this->postJson("/admin/candidate-petitions/{$petition->id}/reject")
            ->assertUnauthorized();
    }
}