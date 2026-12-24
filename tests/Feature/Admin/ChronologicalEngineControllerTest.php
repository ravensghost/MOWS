<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ChronologicalEngine;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\ChronologicalEngineController
 * <-> resources/views/admin/configurations.blade.php (Chronological Engines),
 * covering CRUD for real_world, fractional, and offset engines, active_time_system
 * cache invalidation, 422 validation guards, and 401/403 clearance boundaries.
 */
class ChronologicalEngineControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_create_update_and_delete_a_chronological_engine_and_bust_cache(): void
    {
        $admin = User::factory()->webmaster()->create();

        Cache::forever('active_time_system', ['stale' => true]);

        // 1. Create fractional engine
        $createResponse = $this->actingAs($admin)->postJson('/admin/chronological-engines', [
            'engine_title' => 'Stardate Standard',
            'date_prefix' => 'SD',
            'date_suffix' => ' FE',
            'calculation_algorithm' => 'fractional',
            'base_earth_year' => 2387,
            'base_earth_modifier' => 0,
            'base_system_value' => 50000,
            'temporal_multiplier' => 1000,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $engineId = (int) $createResponse->json('data.id');

        $this->assertFalse(Cache::has('active_time_system'));
        $this->assertDatabaseHas('chronological_engines', [
            'id' => $engineId,
            'engine_title' => 'Stardate Standard',
            'date_prefix' => 'SD',
            'calculation_algorithm' => 'fractional',
            'temporal_multiplier' => 1000,
        ]);

        // 2. Update to offset engine
        Cache::forever('active_time_system', ['stale' => true]);

        $this->actingAs($admin)->putJson("/admin/chronological-engines/{$engineId}", [
            'engine_title' => 'Imperial Offset',
            'calculation_algorithm' => 'offset',
            'date_prefix' => 'Year ',
            'date_suffix' => ' AE (Day {day})',
            'base_earth_year' => 2026,
            'base_earth_modifier' => 0,
            'base_system_value' => 10191,
            'temporal_multiplier' => 1,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertFalse(Cache::has('active_time_system'));
        $this->assertDatabaseHas('chronological_engines', [
            'id' => $engineId,
            'engine_title' => 'Imperial Offset',
            'calculation_algorithm' => 'offset',
            'base_system_value' => 10191,
        ]);

        // 3. Delete engine
        Cache::forever('active_time_system', ['stale' => true]);

        $this->actingAs($admin)->deleteJson("/admin/chronological-engines/{$engineId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertFalse(Cache::has('active_time_system'));
        $this->assertDatabaseMissing('chronological_engines', ['id' => $engineId]);
    }

    #[Test]
    public function store_and_update_reject_invalid_engine_payloads_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $engine = ChronologicalEngine::create([
            'engine_title' => 'Gregorian Fallback',
            'calculation_algorithm' => 'real_world',
        ]);

        $this->actingAs($admin)->postJson('/admin/chronological-engines', [
            'engine_title' => '',
            'calculation_algorithm' => 'invalid_algo',
            'temporal_multiplier' => 'not-numeric',
        ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'engine_title',
                'calculation_algorithm',
                'temporal_multiplier',
            ]);

        $this->actingAs($admin)->putJson("/admin/chronological-engines/{$engine->id}", [
            'engine_title' => '',
            'calculation_algorithm' => 'invalid_algo',
        ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'engine_title',
                'calculation_algorithm',
            ]);
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_chronological_engines(): void
    {
        $member = User::factory()->member()->create();

        $engine = ChronologicalEngine::create([
            'engine_title' => 'Protected Clock',
            'calculation_algorithm' => 'real_world',
        ]);

        $this->actingAs($member)->postJson('/admin/chronological-engines', [
            'engine_title' => 'Unauthorised Clock',
            'date_prefix' => 'UC',
            'calculation_algorithm' => 'fractional',
            'base_earth_year' => 2387,
            'temporal_multiplier' => 1000,
        ])->assertForbidden();

        $this->actingAs($member)->putJson("/admin/chronological-engines/{$engine->id}", [
            'engine_title' => 'Tampered Clock',
            'calculation_algorithm' => 'real_world',
        ])->assertForbidden();

        $this->actingAs($member)->deleteJson("/admin/chronological-engines/{$engine->id}")
            ->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson('/admin/chronological-engines', [
            'engine_title' => 'Guest Clock',
            'date_prefix' => 'GC',
            'calculation_algorithm' => 'fractional',
        ])->assertUnauthorized();

        $this->putJson("/admin/chronological-engines/{$engine->id}", [
            'engine_title' => 'Guest Edit',
            'calculation_algorithm' => 'real_world',
        ])->assertUnauthorized();

        $this->deleteJson("/admin/chronological-engines/{$engine->id}")
            ->assertUnauthorized();
    }
}
