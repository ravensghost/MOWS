<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\LexiconCodex;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Consolidated feature tests for global Configurations, AI hosting & R-S-V interlocks,
 * LexiconCodex translations, ThematicBinding activation, TableOfContent entries,
 * and canonical Blade component rendering.
 */
class SiteConfigurationAndAppearanceTest extends TestCase
{
    use DatabaseTransactions;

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

        $response->assertOk();

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'site_name',
            'configuration_payload' => 'Starbase Alpha - MOWS Engine',
        ]);
    }

    #[Test]
    public function admin_can_create_or_update_a_lexicon_codex_term(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/lexicon-codex', [
            'semantic_token' => 'msg_CustomSystemNotice',
            'translation_payloads' => [
                'gb' => 'All systems operating at nominal efficiency.',
            ],
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('lexicon_codex', [
            'semantic_token' => 'msg_CustomSystemNotice',
            'default_lexicon_string' => 'All systems operating at nominal efficiency.',
        ]);

        $entry = LexiconCodex::where('semantic_token', 'msg_CustomSystemNotice')->firstOrFail();

        $this->assertSame(
            'All systems operating at nominal efficiency.',
            $entry->translation_payloads['gb']
        );
    }

    #[Test]
    public function admin_can_activate_a_thematic_binding_as_global_default(): void
    {
        $admin = User::factory()->webmaster()->create();

        $binding = ThematicBinding::create([
            'binding_title' => 'LCARS Blue',
            'directory_name' => 'lcars_blue',
            'package_version' => '1.0',
            'is_active' => true,
            'is_global_default' => false,
        ]);

        $response = $this->actingAs($admin)->postJson(
            route('admin.thematic_bindings.activate', $binding)
        );

        $response->assertOk();

        $this->assertDatabaseHas('thematic_bindings', [
            'id' => $binding->id,
            'directory_name' => 'lcars_blue',
            'is_global_default' => 1,
        ]);
    }

    #[Test]
    public function admin_can_create_a_table_of_contents_entry(): void
    {
        $admin = User::factory()->webmaster()->create();

        TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'display_location', 'parameter_value' => 'primary'],
            ['parameter_label' => 'Primary']
        );
        TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'access_clearance', 'parameter_value' => 'public'],
            ['parameter_label' => 'Public']
        );

        $response = $this->actingAs($admin)->postJson('/admin/table-of-contents', [
            'translation_code_key' => 'nav_fleet_roster',
            'destination_url' => '/roster',
            'display_location' => 'primary',
            'access_clearance' => 'public',
            'window_target' => '_self',
            'entry_sort_order' => 10,
            'is_visible' => true,
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('table_of_contents', [
            'translation_code_key' => 'nav_fleet_roster',
            'destination_url' => '/roster',
            'display_location' => 'primary',
            'access_clearance' => 'public',
        ]);
    }

    #[Test]
    public function standard_user_cannot_modify_site_configuration_or_appearance(): void
    {
        $member = User::factory()->member()->create();

        $binding = ThematicBinding::create([
            'binding_title' => 'Restricted Theme',
            'directory_name' => 'restricted_theme',
            'package_version' => '1.0',
            'is_active' => true,
            'is_global_default' => false,
        ]);

        $this->actingAs($member)->postJson('/admin/configurations/update', [
            'settings' => ['site_name' => 'Unauthorised'],
        ])->assertForbidden();

        $this->actingAs($member)->postJson('/admin/lexicon-codex', [
            'semantic_token' => 'msg_Blocked',
            'translation_payloads' => ['gb' => 'Blocked'],
        ])->assertForbidden();

        $this->actingAs($member)->postJson(
            route('admin.thematic_bindings.activate', $binding)
        )->assertForbidden();

        $this->actingAs($member)->postJson('/admin/table-of-contents', [
            'translation_code_key' => 'nav_blocked',
            'destination_url' => '/blocked',
            'display_location' => 'primary',
            'access_clearance' => 'public',
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_modify_site_configuration_or_appearance(): void
    {
        $binding = ThematicBinding::create([
            'binding_title' => 'Guest Blocked Theme',
            'directory_name' => 'guest_blocked_theme',
            'package_version' => '1.0',
            'is_active' => true,
            'is_global_default' => false,
        ]);

        $this->postJson('/admin/configurations/update', [
            'settings' => ['site_name' => 'Guest'],
        ])->assertUnauthorized();

        $this->postJson('/admin/lexicon-codex', [
            'semantic_token' => 'msg_Guest',
            'translation_payloads' => ['gb' => 'Guest'],
        ])->assertUnauthorized();

        $this->postJson(
            route('admin.thematic_bindings.activate', $binding)
        )->assertUnauthorized();

        $this->postJson('/admin/table-of-contents', [
            'translation_code_key' => 'nav_guest',
            'destination_url' => '/guest',
        ])->assertUnauthorized();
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
            ->assertViewHas('configSections', function (array $sections): bool {
                foreach ($sections as $section) {
                    if (($section['key'] ?? null) === 'ai') {
                        return ($section['badge']['variant'] ?? null) === 'warning'
                            && ($section['badge']['label'] ?? null) === 'Setup';
                    }
                }

                return false;
            })
            ->assertSee('Setup');
    }

    #[Test]
    public function canonical_table_row_action_slot_and_horizontal_sub_tab_render_primitives(): void
    {
        $tableHtml = Blade::render(<<<'BLADE'
            <x-table type="admin" :headers="['Parameter', 'Actions']">
                <x-table type="row">
                    <td>Chronicle Setting</td>
                    <x-slot:actions>
                        <x-button type="button" size="sm">Modify</x-button>
                    </x-slot:actions>
                </x-table>
            </x-table>
        BLADE);

        $this->assertStringContainsString('data-table', $tableHtml);
        $this->assertStringContainsString('row-actions', $tableHtml);
        $this->assertStringContainsString('Chronicle Setting', $tableHtml);
        $this->assertStringContainsString('Modify', $tableHtml);

        $subTabHtml = Blade::render(<<<'BLADE'
            <x-tab type="sub" layout="row">
                <span>Site Governance</span>
                <span>L-S-V 2-1-2</span>
            </x-tab>
        BLADE);

        $this->assertStringContainsString('bg-panel-sub', $subTabHtml);
        $this->assertStringContainsString('bar-between', $subTabHtml);
        $this->assertStringContainsString('Site Governance', $subTabHtml);
        $this->assertStringContainsString('L-S-V 2-1-2', $subTabHtml);
    }
}