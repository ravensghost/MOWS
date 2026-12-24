<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Configuration;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\ConfigurationController <-> resources/views/admin/configurations.blade.php,
 * covering global settings updates, statutory minimum_joining_age & L-S-V/R-S-V clamping,
 * three-mode AI hosting & secret masking, R-S-V tool interlocks, and 401/403/422 guards.
 */
class ConfigurationControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function setConfig(string $token, string $value): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => $token],
            ['configuration_payload' => $value]
        );

        Cache::forget('global_settings');
        Cache::forget('configurations_global');
    }

    #[Test]
    public function admin_can_update_global_configurations(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'settings' => [
                'site_name' => 'Starbase Alpha - MOWS Engine',
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'site_name',
            'configuration_payload' => 'Starbase Alpha - MOWS Engine',
        ]);
    }

    #[Test]
    public function standard_user_and_guest_cannot_modify_configurations(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/admin/configurations/update', [
            'settings' => ['site_name' => 'Unauthorised'],
        ])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson('/admin/configurations/update', [
            'settings' => ['site_name' => 'Guest'],
        ])->assertUnauthorized();
    }

    #[Test]
    public function configuration_update_clamps_minimum_joining_age_to_statutory_values(): void
    {
        $admin = User::factory()->webmaster()->create();

        // 1. Valid statutory tier (18+) is saved cleanly.
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '18',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '18',
        ]);

        // 2. Below-floor value (e.g. 10) is clamped back to the 13+ hard floor.
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '10',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '13',
        ]);
    }

    #[Test]
    public function admin_can_update_and_clamp_site_lsv_and_rsv_rating_configurations(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'settings' => [
                'rating_language_max' => '9',
                'rating_sex_max' => '-2',
                'rating_violence_max' => '2',
                'ai_policy_rating' => '1-5-0',
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'rating_language_max',
            'configuration_payload' => '3',
        ]);
        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'rating_sex_max',
            'configuration_payload' => '0',
        ]);
        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'rating_violence_max',
            'configuration_payload' => '2',
        ]);
        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_policy_rating',
            'configuration_payload' => '1-3-0',
        ]);

        // Invalid R-S-V format normalises safely to 0-0-0
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'settings' => [
                'ai_policy_rating' => 'invalid-value',
            ],
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_policy_rating',
            'configuration_payload' => '0-0-0',
        ]);
    }

    #[Test]
    public function configurations_page_displays_lsv_rsv_controls_and_international_statutory_notice(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->get('/admin/configurations');

        $response->assertOk()
            ->assertSee('rating_language_max')
            ->assertSee('rating_sex_max')
            ->assertSee('rating_violence_max')
            ->assertSee('ai_policy_rating')
            ->assertSee('UK Online Safety Act')
            ->assertSee('COPPA')
            ->assertSee('Digital Services Act (DSA)')
            ->assertSee("Australia's Online Safety Act");
    }

    #[Test]
    public function setting_lsv_to_three_auto_promotes_and_locks_minimum_joining_age_at_18(): void
    {
        $admin = User::factory()->webmaster()->create();

        // Start at 13+ with moderate L-S-V
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'settings' => [
                'minimum_joining_age' => '13',
                'rating_language_max' => '2',
                'rating_sex_max' => '1',
                'rating_violence_max' => '2',
            ],
        ])->assertOk();

        // Raising any L-S-V ceiling to 3 automatically promotes minimum_joining_age to 18
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'rating_violence_max',
            'configuration_payload' => '3',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '18',
        ]);

        // Attempting to lower minimum_joining_age below 18 while any L-S-V is 3 is blocked (422)
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '16',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '18',
        ]);

        // Lowering all L-S-V ceilings back to <= 2 unlocks minimum_joining_age
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'rating_violence_max',
            'configuration_payload' => '2',
        ])->assertOk();

        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '16',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '16',
        ]);
    }

    #[Test]
    public function three_mode_ai_hosting_auto_fills_local_preset_and_protects_stored_secrets(): void
    {
        $admin = User::factory()->webmaster()->create();

        // 1. Switching local runtime preset to Ollama auto-fills its default endpoint
        $this->setConfig('ai_local_endpoint', '');
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'local',
        ])->assertOk();

        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_local_driver',
            'configuration_payload' => 'ollama',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'local',
        ]);
        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_last_active_mode',
            'configuration_payload' => 'local',
        ]);
        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_local_endpoint',
            'configuration_payload' => 'http://127.0.0.1:11434/v1',
        ]);

        // 2. Saving a cloud API key masks the response payload whilst storing the raw key
        $secretResponse = $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_api_key',
            'configuration_payload' => 'sk-test-secret-9999',
        ]);

        $secretResponse->assertOk()
            ->assertJsonPath('data.ai_api_key.configuration_payload', '••••••••');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_api_key',
            'configuration_payload' => 'sk-test-secret-9999',
        ]);

        // 3. Submitting a blank or bullet-masked value preserves the stored secret
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_api_key',
            'configuration_payload' => '••••••••',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_api_key',
            'configuration_payload' => 'sk-test-secret-9999',
        ]);

        // 4. Submitting clear_secret explicitly wipes the stored secret
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_api_key',
            'configuration_payload' => '',
            'clear_secret' => '1',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_api_key',
            'configuration_payload' => '',
        ]);
    }

    #[Test]
    public function rsv_locks_disallowed_ai_tools_and_auto_switches_ai_mode_off_when_no_tools_remain(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->setConfig('ai_mode', 'local');
        $this->setConfig('ai_local_endpoint', 'http://127.0.0.1:1234/v1');
        $this->setConfig('ai_policy_rating', '1-0-0');

        // Attempting to enable an S2+ tool under R1-S0-V0 is rejected with 422
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_tool_lore_seeder_enabled',
            'configuration_payload' => '1',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Dropping R-S-V to 0-0-0 automatically turns ai_mode off and remembers 'local'
        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_policy_rating',
            'rsv_r' => '0',
            'rsv_s' => '0',
            'rsv_v' => '0',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'off',
        ]);
        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_last_active_mode',
            'configuration_payload' => 'local',
        ]);
    }

    #[Test]
    public function raising_rsv_from_zero_auto_restores_saved_local_or_cloud_hosting_mode(): void
    {
        $admin = User::factory()->webmaster()->create();

        // Case A: Local endpoint saved -> 0-0-0 to 1-0-0 auto-restores 'local'
        $this->setConfig('ai_policy_rating', '0-0-0');
        $this->setConfig('ai_mode', 'off');
        $this->setConfig('ai_last_active_mode', '');
        $this->setConfig('ai_local_endpoint', 'http://127.0.0.1:1234/v1');
        $this->setConfig('ai_local_model', '');
        $this->setConfig('ai_api_key', '');

        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_policy_rating',
            'rsv_r' => '1',
            'rsv_s' => '0',
            'rsv_v' => '0',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'local',
        ]);

        // Case B: Only Cloud API key saved -> 0-0-0 to 0-1-0 auto-restores 'cloud'
        $this->setConfig('ai_policy_rating', '0-0-0');
        $this->setConfig('ai_mode', 'off');
        $this->setConfig('ai_last_active_mode', '');
        $this->setConfig('ai_local_endpoint', '');
        $this->setConfig('ai_local_model', '');
        $this->setConfig('ai_api_key', 'sk-cloud-restore-1234');

        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_policy_rating',
            'rsv_r' => '0',
            'rsv_s' => '1',
            'rsv_v' => '0',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'cloud',
        ]);

        // Case C: Both Local and Cloud configured -> honours ai_last_active_mode ('cloud')
        $this->setConfig('ai_policy_rating', '0-0-0');
        $this->setConfig('ai_mode', 'off');
        $this->setConfig('ai_last_active_mode', 'cloud');
        $this->setConfig('ai_local_endpoint', 'http://127.0.0.1:1234/v1');
        $this->setConfig('ai_api_key', 'sk-cloud-restore-1234');

        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_policy_rating',
            'rsv_r' => '1',
            'rsv_s' => '1',
            'rsv_v' => '0',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'cloud',
        ]);
    }

    #[Test]
    public function raising_rsv_without_saved_ai_host_keeps_mode_off_and_displays_setup_warning_badge(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->setConfig('ai_policy_rating', '0-0-0');
        $this->setConfig('ai_mode', 'off');
        $this->setConfig('ai_last_active_mode', '');
        $this->setConfig('ai_local_endpoint', '');
        $this->setConfig('ai_local_model', '');
        $this->setConfig('ai_api_key', '');

        $this->actingAs($admin)->postJson('/admin/configurations/update', [
            'configuration_token' => 'ai_policy_rating',
            'rsv_r' => '1',
            'rsv_s' => '0',
            'rsv_v' => '0',
        ])->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'off',
        ]);

        $page = $this->actingAs($admin)->get('/admin/configurations');

        $page->assertOk()
            ->assertSee('AI Assistant &amp; Generation Engine', false);

        $this->assertMatchesRegularExpression(
            '/bg-badge-danger[^>]*>\s*Setup\s*<\/span>/s',
            (string) $page->getContent()
        );
    }
}
