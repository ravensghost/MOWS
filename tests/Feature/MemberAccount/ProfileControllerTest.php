<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\User;
use App\Services\PackBridgeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for ProfileController, normalised user_configurations preferences,
 * modular /dashboard rendering, PackBridgeService::UserSettingsSectionProvider,
 * timezone conversion, and @alpinejs/persist component state contracts.
 */
class ProfileControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function authenticated_member_can_update_profile_via_ajax(): void
    {
        $member = User::factory()->member()->create([
            'name' => 'Original Name',
            'email' => 'original@example.com',
        ]);

        $response = $this->actingAs($member)->patchJson('/profile', [
            'name' => 'Updated Member',
            'email' => 'updated@example.com',
            'twitter_handle' => 'updatedhandle',
            'facebook_handle' => 'updatedfb',
            'discord_id' => '123456789012345678',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Updated Member')
            ->assertJsonPath('data.email', 'updated@example.com');

        $fresh = $member->fresh();
        $this->assertSame('Updated Member', $fresh->name);
        $this->assertSame('updated@example.com', $fresh->email);
        $this->assertSame('updatedhandle', $fresh->twitter_handle);
        $this->assertSame('updatedfb', $fresh->facebook_handle);
        $this->assertSame('123456789012345678', $fresh->getAttr('discord_id'));
        $this->assertNull($fresh->email_verified_at);
    }

    #[Test]
    public function invalid_profile_update_returns_422_and_guests_receive_401(): void
    {
        // Assert guest guard before authenticating the test session
        $this->patchJson('/profile', [
            'name' => 'Guest Attempt',
            'email' => 'guest@example.com',
        ])->assertUnauthorized();

        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->patchJson('/profile', [
                'name' => '',
                'email' => 'not-an-email',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['name', 'email']);
    }

    #[Test]
    public function authenticated_member_can_save_user_configurations_into_normalised_attributes(): void
    {
        $member = User::factory()->member()->create();

        $response = $this->actingAs($member)->patchJson('/profile/configurations', [
            'selected_skin' => 'default',
            'shell_colour_mode' => 'dark',
            'lexicon_version' => 'gb',
            'reading_font' => 'Open Dyslexic',
            'timezone' => 'Europe/London',
            'ui_font_scale' => '125',
            'container_width_override' => 'full',
            'compact_chrome' => true,
            'high_visibility_focus' => true,
            'disable_alert_tinting' => true,
            'tab_default_state' => 'remember',
            'notifications_onsite_enabled' => true,
            'notifications_email_enabled' => false,
            'notifications_pbem_enabled' => true,
            'content_shield_bypass' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.timezone', 'Europe/London')
            ->assertJsonPath('data.ui_font_scale', '125')
            ->assertJsonPath('data.container_width_override', 'full')
            ->assertJsonPath('data.tab_default_state', 'remember')
            ->assertJsonPath('data.compact_chrome', '1')
            ->assertJsonPath('data.high_visibility_focus', '1')
            ->assertJsonPath('data.disable_alert_tinting', '1');

        $fresh = $member->fresh();
        $this->assertSame('default', $fresh->getAttr('selected_skin'));
        $this->assertSame('dark', $fresh->getAttr('shell_colour_mode'));
        $this->assertSame('gb', $fresh->getAttr('lexicon_version'));
        $this->assertSame('Open Dyslexic', $fresh->getAttr('reading_font'));
        $this->assertSame('Europe/London', $fresh->getAttr('timezone'));
        $this->assertSame('125', $fresh->getAttr('ui_font_scale'));
        $this->assertSame('full', $fresh->getAttr('container_width_override'));
        $this->assertSame('1', $fresh->getAttr('compact_chrome'));
        $this->assertSame('1', $fresh->getAttr('high_visibility_focus'));
        $this->assertSame('1', $fresh->getAttr('disable_alert_tinting'));
        $this->assertSame('remember', $fresh->getAttr('tab_default_state'));
        $this->assertSame('1', $fresh->getAttr('notifications_onsite_enabled'));
        $this->assertSame('0', $fresh->getAttr('notifications_email_enabled'));
        $this->assertSame('1', $fresh->getAttr('notifications_pbem_enabled'));
    }

    #[Test]
    public function user_configurations_reject_invalid_values_and_respect_locked_theme_governance(): void
    {
        // Assert guest guard before authenticating the test session
        $this->patchJson('/profile/configurations', [
            'ui_font_scale' => '125',
        ])->assertUnauthorized();

        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->patchJson('/profile/configurations', [
                'timezone' => 'Mars/Olympus_Mons',
                'ui_font_scale' => '999',
                'container_width_override' => 'ultrawide',
                'tab_default_state' => 'sometimes',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors([
                'timezone',
                'ui_font_scale',
                'container_width_override',
                'tab_default_state',
            ]);

        Configuration::updateOrCreate(
            ['configuration_token' => 'theme_governance'],
            ['configuration_payload' => 'locked']
        );
        Cache::forget(Configuration::CACHE_KEY);

        $this->actingAs($member)
            ->patchJson('/profile/configurations', [
                'selected_skin' => 'default',
                'ui_font_scale' => '112.5',
            ])
            ->assertOk()
            ->assertJsonMissingPath('data.selected_skin');

        $this->assertNull($member->fresh()->getAttr('selected_skin'));
        $this->assertSame('112.5', $member->fresh()->getAttr('ui_font_scale'));
    }

    #[Test]
    public function dashboard_renders_modular_core_blocks_accessibility_attributes_and_pack_settings_sections(): void
    {
        $member = User::factory()->member()->create();
        $member->setAttrs([
            'ui_font_scale' => '150',
            'compact_chrome' => '1',
            'high_visibility_focus' => '1',
            'disable_alert_tinting' => '1',
            'reading_font' => 'Open Dyslexic',
            'container_width_override' => 'full',
        ]);

        $provider = new class
        {
            /**
             * @return array<int, array<string, mixed>>
             */
            public function getUserSettingsSections(?User $user): array
            {
                return [
                    [
                        'id' => 'test_pack_prefs',
                        'title' => 'Injected Pack Preferences',
                        'icon' => 'bi-plug',
                        'view' => 'layouts.partials.alerts',
                        'data' => [],
                        'open' => false,
                        'priority' => 10,
                        'pack' => 'test_pack',
                    ],
                ];
            }
        };

        app(PackBridgeService::class)->registerProvider('UserSettingsSectionProvider', $provider, 'test_pack');

        $response = $this->actingAs($member)->get('/dashboard');

        $response->assertOk()
            ->assertSee('data-ui-font-scale="150"', false)
            ->assertSee('data-compact-chrome="1"', false)
            ->assertSee('data-high-visibility-focus="1"', false)
            ->assertSee('data-disable-alert-tinting="1"', false)
            ->assertSee('data-reading-font="Open Dyslexic"', false)
            ->assertSee('data-layout-container="w-full"', false)
            ->assertSee('id="profile-update-form"', false)
            ->assertSee('id="user-configurations-form"', false)
            ->assertSee('Injected Pack Preferences', false);
    }

    #[Test]
    public function tab_alert_date_toolbar_and_drawer_components_honour_persistence_and_timezone_rules(): void
    {
        $member = User::factory()->member()->create();
        $member->setAttrs([
            'tab_default_state' => 'remember',
            'timezone' => 'America/New_York',
        ]);

        $this->actingAs($member);

        // 1. <x-tab type="accordion"> in remember mode vs :lock-state="true"
        $rememberAccordion = Blade::render('<x-tab type="accordion" title="Panel A" :open="false" state-key="panel_a">Body</x-tab>');
        $this->assertStringContainsString("\$persist(false).as('tab_state:panel_a')", $rememberAccordion);

        $lockedAccordion = Blade::render('<x-tab type="accordion" title="Locked Panel" :open="true" :lock-state="true">Body</x-tab>');
        $this->assertStringNotContainsString('$persist', $lockedAccordion);
        $this->assertStringContainsString('expanded: true', $lockedAccordion);

        // 2. <x-tab type="tabs"> in remember mode
        $rememberTabs = Blade::render(
            '<x-tab type="tabs" active-tab="alpha" :tabs="$tabs" state-key="demo_tabs">Content</x-tab>',
            ['tabs' => ['alpha' => 'Alpha', 'beta' => 'Beta']]
        );
        $this->assertStringContainsString("\$persist('alpha').as('tab_state:demo_tabs')", $rememberTabs);

        // 3. <x-alert> dismissible state-key persistence vs danger / lock-state protection
        $persistedAlert = Blade::render('<x-alert type="info" :dismissible="true" state-key="welcome_tip">Tip</x-alert>');
        $this->assertStringContainsString("\$persist(false).as('alert_dismissed:welcome_tip')", $persistedAlert);

        $dangerAlert = Blade::render('<x-alert type="danger" :dismissible="true" state-key="critical_err">Error</x-alert>');
        $this->assertStringNotContainsString('$persist', $dangerAlert);

        $lockedWarning = Blade::render('<x-alert type="warning" :dismissible="true" state-key="locked_warn" :lock-state="true">Stay</x-alert>');
        $this->assertStringNotContainsString('$persist', $lockedWarning);

        // 4. <x-date type="system"> converts UTC timestamp into member's preferred timezone
        $dateHtml = Blade::render('<x-date type="system" iso="2026-12-30T12:00:00Z" />');
        $this->assertStringContainsString('30 Dec 2026 07:00 EST', $dateHtml);
        $this->assertStringContainsString('2026-12-30T07:00:00-05:00', $dateHtml);

        // 5. <x-tt-tb> collapsible tools drawer & <x-modal type="drawer"> opt-in stateKey persistence
        $toolbarHtml = Blade::render('<x-tt-tb editor="editor" name="bio_text" state-key="bio_toolbar" />');
        $this->assertStringContainsString("\$persist(false).as('tt_tb_tools:bio_toolbar')", $toolbarHtml);

        $drawerHtml = Blade::render('<x-modal type="drawer" show="drawerOpen" state-key="writer_notes">Notes</x-modal>');
        $this->assertStringContainsString("\$persist(false).as('drawer_state:writer_notes')", $drawerHtml);

        // 6. <x-tab type="accordion"> honours server-side 'open' and 'closed' modes
        $member->setAttr('tab_default_state', 'open');
        $forcedOpen = Blade::render('<x-tab type="accordion" title="Open All" :open="false">Body</x-tab>');
        $this->assertStringContainsString('expanded: true', $forcedOpen);

        $member->setAttr('tab_default_state', 'closed');
        $forcedClosed = Blade::render('<x-tab type="accordion" title="Close All" :open="true">Body</x-tab>');
        $this->assertStringContainsString('expanded: false', $forcedClosed);
    }
}
