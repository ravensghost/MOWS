<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\User;
use App\Services\AiLoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for AI-assisted lore generation endpoints, access clearance guards,
 * and Blank Core AI mode configuration boundaries.
 */
class AiIntegrationTest extends TestCase
{
    use DatabaseTransactions;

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
        Configuration::updateOrCreate(
            ['configuration_token' => 'ai_mode'],
            ['configuration_payload' => 'off']
        );

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_mode',
            'configuration_payload' => 'off',
        ]);
    }
}