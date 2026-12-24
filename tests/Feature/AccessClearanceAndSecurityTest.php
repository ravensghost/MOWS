<?php

namespace Tests\Feature;

use App\Models\CandidatePetition;
use App\Models\Configuration;
use App\Models\User;
use App\Models\UserAttribute;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Consolidated feature tests for authentication redirects, member profile updates,
 * Spatie role/permission boundaries, Book module access clearance, age-gate compliance,
 * and endpoint rate limiting.
 */
class AccessClearanceAndSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Flush the cache store so MD5-hashed ThrottleRequests keys never leak across tests.
        Cache::flush();
    }

    // =========================================================================
    // AUTHENTICATION, PROFILE & ACCESS CLEARANCE
    // =========================================================================

    #[Test]
    public function guests_are_redirected_away_from_protected_pages(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/admin/command-centre')->assertRedirect('/login');
        $this->get('/admin/candidate-petitions')->assertRedirect('/login');
    }

    #[Test]
    public function authenticated_users_can_view_their_dashboard(): void
    {
        $user = User::factory()->member()->create();

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    #[Test]
    public function user_can_update_profile_including_social_handles(): void
    {
        $user = User::factory()->member()->create();

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => 'Commander Test',
            'email' => 'commander@mows.engine',
            'twitter_handle' => '@testwriter',
            'facebook_handle' => 'testprofile',
        ]);

        $response->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame('Commander Test', $user->name);
        $this->assertSame('commander@mows.engine', $user->email);
        $this->assertSame('@testwriter', $user->twitter_handle);
        $this->assertSame('testprofile', $user->facebook_handle);
    }

    #[Test]
    public function standard_users_cannot_access_admin_routes_or_mutate_configurations(): void
    {
        $user = User::factory()->member()->create();

        $this->actingAs($user)->get('/admin/command-centre')->assertForbidden();
        $this->actingAs($user)->get('/admin/candidate-petitions')->assertForbidden();
        $this->actingAs($user)->get('/admin/users')->assertForbidden();
        $this->actingAs($user)
            ->postJson('/admin/configurations/update', ['settings' => ['site_name' => 'Blocked']])
            ->assertForbidden();
    }

    #[Test]
    public function webmaster_can_access_admin_command_centre(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->get('/admin/command-centre')->assertOk();
    }

    #[Test]
    public function petition_reviewers_can_access_petition_queue_without_user_or_settings_access(): void
    {
        $reviewerRole = Role::firstOrCreate([
            'name' => 'app_reviewer',
            'guard_name' => 'web',
        ]);
        $reviewerRole->syncPermissions(['applications_vote']);

        $staffUser = User::factory()->create(['role' => 'user']);
        $staffUser->syncRoles([$reviewerRole]);

        $this->actingAs($staffUser)->get('/admin/candidate-petitions')->assertOk();
        $this->actingAs($staffUser)->get('/admin/users')->assertForbidden();
        $this->actingAs($staffUser)
            ->postJson('/admin/configurations/update', ['settings' => ['site_name' => 'Blocked']])
            ->assertForbidden();
    }

    #[Test]
    public function book_modules_require_their_configured_access_clearance(): void
    {
        $secretText = 'CLASSIFIED_COUNCIL_EYES_ONLY_WIDGET_TEXT';
        $gridModule = (object) [
            'id' => 1,
            'grid_module_title' => 'Content',
            'column_span' => 12,
            'row_span' => 1,
        ];
        $module = (object) [
            'module_token' => 'document',
            'module_default_settings' => [],
            'pivot' => (object) [
                'is_visible' => true,
                'grid_module_id' => 1,
                'module_sort_order' => 0,
                'access_clearance' => 'applications_view',
                'book_config' => ['title' => 'Council Box', 'content' => "<p>{$secretText}</p>"],
            ],
        ];
        $book = (object) [
            'grid' => (object) ['gridModules' => collect([$gridModule])],
            'modules' => collect([$module]),
        ];

        $standardUser = User::factory()->member()->create();
        $this->actingAs($standardUser);
        $hiddenContent = Blade::render('<x-grid-wrapper :book="$book" />', ['book' => $book]);
        $this->assertStringNotContainsString($secretText, $hiddenContent);

        $councilUser = User::factory()->member()->create();
        $councilUser->givePermissionTo('applications_view');
        $this->actingAs($councilUser);
        $visibleContent = Blade::render('<x-grid-wrapper :book="$book" />', ['book' => $book]);
        $this->assertStringContainsString($secretText, $visibleContent);
    }

    #[Test]
    public function admin_can_create_access_clearance_role(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson(route('admin.access_clearance_roles.store'), [
            'name' => 'Fleet Overseer',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('roles', [
            'name' => 'Fleet Overseer',
            'guard_name' => 'web',
        ]);
    }

    #[Test]
    public function standard_user_cannot_create_access_clearance_role(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson(route('admin.access_clearance_roles.store'), [
            'name' => 'Unauthorised Role',
        ])->assertForbidden();
    }

    // =========================================================================
    // AGE-GATE COMPLIANCE & ZERO-RETENTION CONSENT
    // =========================================================================

    #[Test]
    public function registration_is_blocked_with_zero_retention_when_age_or_terms_not_accepted(): void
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

        // Zero-retention guarantee: no user or user_attributes rows are persisted.
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertGuest();
    }

    #[Test]
    public function eligible_registration_records_consent_timestamps_and_threshold_in_user_attributes(): void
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

    #[Test]
    public function candidate_petition_blocks_submission_without_age_and_terms_confirmation(): void
    {
        Http::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'minimum_joining_age'],
            ['configuration_payload' => '16']
        );

        $user = User::factory()->member()->create();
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

    #[Test]
    public function candidate_petition_succeeds_and_records_missing_consent_attributes(): void
    {
        Http::fake();

        Configuration::updateOrCreate(
            ['configuration_token' => 'minimum_joining_age'],
            ['configuration_payload' => '16']
        );

        $user = User::factory()->member()->create();

        // Ensure the user starts without prior consent attributes.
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

    #[Test]
    public function configuration_update_clamps_minimum_joining_age_to_statutory_values(): void
    {
        $admin = User::factory()->webmaster()->create();

        // 1. Valid statutory tier (18+) is saved cleanly.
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

        // 2. Below-floor value (e.g. 10) is clamped back to the 13+ hard floor.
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

    // =========================================================================
    // RATE LIMITING & THROTTLING
    // =========================================================================

    #[Test]
    public function login_attempts_are_throttled_after_five_failed_requests(): void
    {
        $payload = [
            'email' => 'throttled@mows.engine',
            'password' => 'wrongpassword',
        ];

        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/login', $payload);
            $this->assertNotSame(429, $response->getStatusCode());
        }

        $response = $this->postJson('/login', $payload);
        $response->assertStatus(429);
        $response->assertJson([
            'status' => 'error',
            'redirect' => null,
        ]);
        $this->assertArrayHasKey('retry_after', $response->json('data'));
    }

    #[Test]
    public function registration_attempts_are_throttled_after_five_requests(): void
    {
        $payload = [
            'name' => 'Throttle Test',
            'email' => 'reg_throttle@mows.engine',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];

        for ($i = 0; $i < 5; $i++) {
            $response = $this->post('/register', $payload);
            $this->assertNotSame(429, $response->getStatusCode());
        }

        $response = $this->postJson('/register', $payload);
        $response->assertStatus(429);
        $response->assertJson([
            'status' => 'error',
        ]);
    }

    #[Test]
    public function public_submissions_are_throttled_after_ten_requests(): void
    {
        $payload = [
            'name' => 'Candidate',
            'email' => 'candidate@mows.engine',
            'persona_name' => 'Cadet Throttle',
            'sample_post' => 'Sample authoring text for candidate petition.',
        ];

        for ($i = 0; $i < 10; $i++) {
            $response = $this->postJson('/form/application', $payload);
            $this->assertNotSame(429, $response->getStatusCode());
        }

        $response = $this->postJson('/form/application', $payload);
        $response->assertStatus(429);
        $response->assertJson([
            'status' => 'error',
        ]);
    }

    #[Test]
    public function public_api_endpoints_are_rate_limited(): void
    {
        $response = $this->getJson('/api/engine/version');

        $response->assertOk();
        $this->assertTrue($response->headers->has('X-RateLimit-Limit'));
        $this->assertSame('60', (string) $response->headers->get('X-RateLimit-Limit'));
    }
}
