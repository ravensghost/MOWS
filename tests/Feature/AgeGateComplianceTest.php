<?php

namespace Tests\Feature;

use App\Models\CandidatePetition;
use App\Models\Configuration;
use App\Models\User;
use App\Models\UserAttribute;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgeGateComplianceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_registration_is_blocked_with_zero_retention_when_age_or_terms_not_accepted(): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => 'minimum_joining_age'],
            ['configuration_payload' => '16']
        );

        $email = 'ineligible.applicant@example.test';

        $response = $this->postJson('/register', [
            'name' => 'Underage Applicant',
            'email' => $email,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'age_confirmed' => false,
            'terms_accepted' => false,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['age_confirmed', 'terms_accepted']);

        // Zero-retention guarantee: no user or user_attributes rows are persisted
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertGuest();
    }

    public function test_eligible_registration_records_consent_timestamps_and_threshold_in_user_attributes(): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => 'minimum_joining_age'],
            ['configuration_payload' => '18']
        );

        $email = 'eligible.writer@example.test';

        $response = $this->postJson('/register', [
            'name' => 'Eligible Writer',
            'email' => $email,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'age_confirmed' => '1',
            'terms_accepted' => '1',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $user = User::where('email', $email)->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertNotEmpty($user->getAttr('age_confirmed_at'));
        $this->assertNotEmpty($user->getAttr('terms_accepted_at'));
        $this->assertSame('18', (string) $user->getAttr('minimum_joining_age_at_signup'));
    }

    public function test_candidate_petition_blocks_submission_without_age_and_terms_confirmation(): void
    {
        Http::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'minimum_joining_age'],
            ['configuration_payload' => '16']
        );

        $user = User::factory()->create(['role' => 'user']);
        $initialPetitionCount = CandidatePetition::where('user_id', $user->id)->count();

        $response = $this->actingAs($user)->postJson('/form/submit/application', [
            'field_1' => 'Commander Blocked',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['age_confirmed', 'terms_accepted']);

        $this->assertSame(
            $initialPetitionCount,
            CandidatePetition::where('user_id', $user->id)->count()
        );
    }

    public function test_candidate_petition_succeeds_and_records_missing_consent_attributes(): void
    {
        Http::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'minimum_joining_age'],
            ['configuration_payload' => '16']
        );

        $user = User::factory()->create(['role' => 'user']);

        // Ensure the user starts without prior consent attributes
        UserAttribute::where('user_id', $user->id)
            ->whereIn('attribute_key', ['age_confirmed_at', 'terms_accepted_at', 'minimum_joining_age_at_signup'])
            ->delete();
        $user->load('attributes');

        $response = $this->actingAs($user)->postJson('/form/submit/application', [
            'field_1' => 'Lieutenant Verified',
            'age_confirmed' => '1',
            'terms_accepted' => '1',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('candidate_petitions', [
            'user_id' => $user->id,
            'proposed_persona_name' => 'Lieutenant Verified',
            'petition_status' => 'Pending',
        ]);

        $user->refresh();
        $this->assertNotEmpty($user->getAttr('age_confirmed_at'));
        $this->assertNotEmpty($user->getAttr('terms_accepted_at'));
        $this->assertSame('16', (string) $user->getAttr('minimum_joining_age_at_signup'));
    }

    public function test_configuration_update_clamps_minimum_joining_age_to_statutory_values(): void
    {
        $admin = User::factory()->create(['role' => 'webmaster']);

        // 1. Valid statutory tier (18+) is saved cleanly via Modal 1's single-token payload
        $validResponse = $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '18',
        ]);

        $validResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '18',
        ]);

        // 2. Below-floor or unsupported value (e.g. 10) is clamped back to the 13+ hard floor
        $invalidResponse = $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '10',
        ]);

        $invalidResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '13',
        ]);
    }
}