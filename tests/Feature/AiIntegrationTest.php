<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\User;
use App\Services\AiContentService;
use App\Services\AiCore;
use App\Services\AiLoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for AI-assisted lore generation endpoints, access clearance guards,
 * central AiCore::isToolEnabled() R-S-V gating, L-S-V prompt boundaries, and telemetry.
 */
class AiIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('global_settings');
        Cache::forget('configurations_global');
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
    public function admin_can_generate_a_division_description(): void
    {
        $admin = User::factory()->webmaster()->create();

        $aiLoreService = Mockery::mock(AiLoreService::class);
        $aiLoreService->shouldReceive('generateSectionDescription')
            ->once()
            ->with('Tactical Operations', 'Focus on defense and security.')
            ->andReturn('The division safeguards operational readiness.');
        $this->app->instance(AiLoreService::class, $aiLoreService);

        $response = $this->actingAs($admin)->postJson('/admin/divisions/generate-synopsis', [
            'division_title' => 'Tactical Operations',
            'prompt_hint' => 'Focus on defense and security.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.division_synopsis', 'The division safeguards operational readiness.');
    }

    #[Test]
    public function admin_can_generate_a_division_description_without_prompt_hint(): void
    {
        $admin = User::factory()->webmaster()->create();

        $aiLoreService = Mockery::mock(AiLoreService::class);
        $aiLoreService->shouldReceive('generateSectionDescription')
            ->once()
            ->with('Engineering Corps', Mockery::any())
            ->andReturn('Maintains core infrastructure and technical systems.');
        $this->app->instance(AiLoreService::class, $aiLoreService);

        $response = $this->actingAs($admin)->postJson('/admin/divisions/generate-synopsis', [
            'division_title' => 'Engineering Corps',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.division_synopsis', 'Maintains core infrastructure and technical systems.');
    }

    #[Test]
    public function standard_user_cannot_generate_a_division_description(): void
    {
        $member = User::factory()->member()->create();

        $aiLoreService = Mockery::mock(AiLoreService::class);
        $aiLoreService->shouldNotReceive('generateSectionDescription');
        $this->app->instance(AiLoreService::class, $aiLoreService);

        $this->actingAs($member)->postJson('/admin/divisions/generate-synopsis', [
            'division_title' => 'Unauthorised Division',
            'prompt_hint' => 'Should be blocked.',
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_generate_a_division_description(): void
    {
        $aiLoreService = Mockery::mock(AiLoreService::class);
        $aiLoreService->shouldNotReceive('generateSectionDescription');
        $this->app->instance(AiLoreService::class, $aiLoreService);

        $this->postJson('/admin/divisions/generate-synopsis', [
            'division_title' => 'Guest Division',
        ])->assertUnauthorized();
    }

    #[Test]
    public function division_synopsis_generation_requires_a_division_title(): void
    {
        $admin = User::factory()->webmaster()->create();

        $aiLoreService = Mockery::mock(AiLoreService::class);
        $aiLoreService->shouldNotReceive('generateSectionDescription');
        $this->app->instance(AiLoreService::class, $aiLoreService);

        $this->actingAs($admin)->postJson('/admin/divisions/generate-synopsis', [
            'prompt_hint' => 'Missing title payload.',
        ])->assertStatus(422);
    }

    #[Test]
    public function ai_mode_configuration_persists_dormant_off_state(): void
    {
        $this->setConfig('ai_mode', 'off');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'off',
        ]);
        $this->assertFalse(app(AiCore::class)->isEnabled());
    }

    #[Test]
    public function ai_core_is_tool_enabled_enforces_three_part_mode_rsv_and_toggle_gate(): void
    {
        $aiCore = app(AiCore::class);

        // 1. Dormant ai_mode = off blocks all tools even at R-S-V 3-3-3
        $this->setConfig('ai_mode', 'off');
        $this->setConfig('ai_policy_rating', '3-3-3');
        $this->setConfig('ai_tool_proofread_enabled', '1');

        $this->assertTrue($aiCore->isToolCapableByRsv('ai_tool_proofread_enabled'));
        $this->assertFalse($aiCore->isToolEnabled('ai_tool_proofread_enabled'));

        // 2. Active ai_mode = local with R-S-V 1-0-0 unlocks R1+ only, keeping R2+ and S2+ locked
        $this->setConfig('ai_mode', 'local');
        $this->setConfig('ai_policy_rating', '1-0-0');

        $this->assertTrue($aiCore->isToolEnabled('ai_tool_proofread_enabled'));
        $this->assertFalse($aiCore->isToolEnabled('ai_tool_npc_dialogue_enabled'));
        $this->assertFalse($aiCore->isToolEnabled('ai_tool_lore_seeder_enabled'));
        $this->assertFalse($aiCore->isToolEnabled('ai_tool_portrait_forge_enabled'));

        // 3. Explicit per-tool toggle off blocks an otherwise R-S-V-permitted tool
        $this->setConfig('ai_policy_rating', '3-3-3');
        $this->setConfig('ai_tool_proofread_enabled', '0');

        $this->assertTrue($aiCore->isToolCapableByRsv('ai_tool_proofread_enabled'));
        $this->assertFalse($aiCore->isToolEnabled('ai_tool_proofread_enabled'));

        // 4. Unknown tool tokens fail closed
        $this->assertFalse($aiCore->isToolEnabled('ai_tool_nonexistent_enabled'));
    }

    #[Test]
    public function ai_core_injects_lsv_maturity_directive_separately_from_rsv_policy(): void
    {
        $this->setConfig('ai_mode', 'local');
        $this->setConfig('ai_local_driver', 'lm_studio');
        $this->setConfig('ai_local_endpoint', 'http://127.0.0.1:1234/v1');
        $this->setConfig('ai_local_model', 'test-local-model');
        $this->setConfig('rating_language_max', '3');
        $this->setConfig('rating_sex_max', '0');
        $this->setConfig('rating_violence_max', '2');
        $this->setConfig('ai_policy_rating', '1-2-0');

        Http::fake([
            'http://127.0.0.1:1234/v1/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Local response verified.']],
                ],
            ], 200),
        ]);

        $uniquePrompt = 'Verify LSV prompt boundary ' . uniqid();
        $result = app(AiCore::class)->generate($uniquePrompt);

        $this->assertSame('Local response verified.', $result);

        Http::assertSent(function (HttpClientRequest $request): bool {
            $userMessage = (string) ($request['messages'][1]['content'] ?? '');

            return $request->url() === 'http://127.0.0.1:1234/v1/chat/completions'
                && str_contains($userMessage, 'Content Rating Policy (Language-Sex-Violence): 3-0-2')
                && ! str_contains($userMessage, '1-2-0');
        });
    }

    #[Test]
    public function ai_services_enforce_central_tool_gates_without_dispatching_http_calls(): void
    {
        Http::fake();

        $this->setConfig('ai_mode', 'local');
        $this->setConfig('ai_policy_rating', '1-0-0');
        $this->setConfig('ai_tool_proofread_enabled', '0');

        // Disabled proofreader returns original prose untouched with zero outbound calls
        $originalHtml = '<p>Original untouched roleplay prose.</p>';
        $this->assertSame($originalHtml, app(AiContentService::class)->proofreadContent($originalHtml));
        Http::assertNothingSent();

        // Lore seeder requires S2+, so S0 throws cleanly before calling AiCore::generate()
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('AI Lore Seeder is disabled or locked by the site R-S-V policy.');

        app(AiLoreService::class)->generateDivisionDescription('Science Directorate');
    }

    #[Test]
    public function telemetry_endpoint_reports_active_rsv_ai_policy_rating(): void
    {
        Cache::flush();
        $this->setConfig('ai_policy_rating', '2-1-3');

        $response = $this->getJson('/api/engine/telemetry');

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.ai_rating', '2-1-3');
    }
}