<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Configuration;
use App\Models\LexiconCodex;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\LexiconCodexController & SemanticLanguageController
 * <-> resources/views/admin/lexicon_codex.blade.php, covering term creation/updates,
 * locale deletion gb-fallback, non-gb clear confirmation guardrails, audit logging,
 * and 401/403/422 clearance boundaries.
 */
class LexiconCodexControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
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
    public function deleting_custom_lexicon_locale_reverts_global_and_user_preferences_to_gb(): void
    {
        $admin = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create();
        $member->setAttr('lexicon_version', 'fr');

        Configuration::updateOrCreate(
            ['configuration_token' => 'global_lexicon_setting'],
            ['configuration_payload' => 'fr']
        );

        LexiconCodex::updateOrCreate(
            ['semantic_token' => 'test_hardening_sample'],
            [
                'prefix_group_title' => 'test',
                'group_title' => 'hardening',
                'default_lexicon_string' => 'Sample',
                'translation_payloads' => ['gb' => 'Sample', 'fr' => 'Exemple'],
            ]
        );

        $this->actingAs($admin)
            ->deleteJson('/admin/lexicon-codex/language/fr')
            ->assertOk()
            ->assertJsonPath('data.fallback_locale', 'gb');

        $this->assertSame(
            'gb',
            Configuration::where('configuration_token', 'global_lexicon_setting')->value('configuration_payload')
        );
        $this->assertSame('gb', $member->fresh()->getAttr('lexicon_version'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'lexicon.language_deleted',
            'user_id' => $admin->id,
        ]);
    }

    #[Test]
    public function clearing_non_gb_locale_requires_confirmation_and_clearing_gb_preserves_other_locales(): void
    {
        $admin = User::factory()->webmaster()->create();

        $entry = LexiconCodex::updateOrCreate(
            ['semantic_token' => 'test_clear_guard_sample'],
            [
                'prefix_group_title' => 'test',
                'group_title' => 'clear',
                'default_lexicon_string' => 'Hello',
                'translation_payloads' => ['gb' => 'Hello', 'de' => 'Hallo'],
            ]
        );

        // 1. Clearing non-gb without confirmed=true must fail with 422
        $this->actingAs($admin)
            ->deleteJson('/admin/lexicon-codex/language/de/clear')
            ->assertStatus(422)
            ->assertJsonPath('data.requires_confirmation', true);

        // 2. Clearing gb must NOT truncate other languages ('de' stays intact)
        $this->actingAs($admin)
            ->deleteJson('/admin/lexicon-codex/language/gb/clear')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $refreshed = $entry->fresh();
        $this->assertNotNull($refreshed);
        $this->assertArrayNotHasKey('gb', $refreshed->translation_payloads);
        $this->assertSame('Hallo', $refreshed->translation_payloads['de'] ?? null);

        // 3. Clearing non-gb WITH confirmed=true succeeds
        $this->actingAs($admin)
            ->deleteJson('/admin/lexicon-codex/language/de/clear', ['confirmed' => true])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_lexicon_codex(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/admin/lexicon-codex', [
            'semantic_token' => 'msg_Blocked',
            'translation_payloads' => ['gb' => 'Blocked'],
        ])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson('/admin/lexicon-codex', [
            'semantic_token' => 'msg_Guest',
            'translation_payloads' => ['gb' => 'Guest'],
        ])->assertUnauthorized();
    }
}
