<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Folio;
use App\Models\FolioRevision;
use App\Models\Persona;
use App\Models\PublicationState;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Volume;
use App\Services\DatabaseHealthService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for DatabaseHealthService, shared-hosting space reporting,
 * zero-cron / scheduler pruning, Redis skip guards, and configuration clamping.
 */
class DatabaseHealthAndPruningTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function health_report_returns_cached_plain_array_summary_with_iso_timestamp(): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => 'db_space_cap_mb'],
            ['configuration_payload' => '512']
        );

        $service = app(DatabaseHealthService::class);
        $report = $service->getHealthReport(forceRefresh: true);

        $this->assertIsArray($report);
        $this->assertSame(512, $report['cap_mb']);
        $this->assertContains($report['status'], ['healthy', 'warning', 'critical']);
        $this->assertContains($report['badge_variant'], ['success', 'warning', 'danger']);
        $this->assertIsArray($report['top_tables']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', (string) $report['checked_at']);
        $this->assertTrue(Cache::has(DatabaseHealthService::HEALTH_CACHE_KEY));
    }

    #[Test]
    public function pruning_enforces_folio_revisions_cap_per_folio(): void
    {
        $user = User::factory()->member()->create();
        $persona = Persona::create([
            'user_id' => $user->id,
            'persona_name' => 'Prune Test Persona ' . uniqid(),
            'persona_status' => 'active',
        ]);
        $shelf = Shelf::create([
            'shelf_title' => 'Prune Shelf ' . uniqid(),
            'shelf_sort_order' => 1,
        ]);
        $state = PublicationState::firstOrCreate(
            ['state_token' => 'active'],
            ['state_title' => 'Active', 'state_sort_order' => 1]
        );
        $volume = Volume::create([
            'shelf_id' => $shelf->id,
            'publication_state_id' => $state->id,
            'volume_title' => 'Prune Volume',
            'volume_sort_order' => 1,
        ]);
        $folio = Folio::create([
            'volume_id' => $volume->id,
            'user_id' => $user->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'folio_title' => 'Prune Target Folio',
            'ic_day' => 1,
            'ic_time' => '0900',
            'scene_location' => 'Engineering',
            'content_tier_l' => 0,
            'content_tier_s' => 0,
            'content_tier_v' => 0,
            'folio_text' => '<p>Latest prose.</p>',
            'folio_status' => 'draft',
        ]);

        // Create 5 revision snapshots with ascending timestamps
        $createdIds = [];
        for ($i = 1; $i <= 5; $i++) {
            $rev = FolioRevision::create([
                'folio_id' => $folio->id,
                'user_id' => $user->id,
                'revision_text' => "<p>Revision {$i}</p>",
                'created_at' => now()->subMinutes(10 - $i),
                'updated_at' => now()->subMinutes(10 - $i),
            ]);
            $createdIds[] = $rev->id;
        }

        Configuration::updateOrCreate(
            ['configuration_token' => 'folio_revisions_max_per_folio'],
            ['configuration_payload' => '2']
        );

        $summary = app(DatabaseHealthService::class)->runPruning();

        $this->assertTrue($summary['ran']);
        $this->assertGreaterThanOrEqual(3, $summary['folio_revisions_pruned']);

        $remainingIds = FolioRevision::where('folio_id', $folio->id)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->assertCount(2, $remainingIds);
        $this->assertSame([$createdIds[3], $createdIds[4]], $remainingIds);
    }

    #[Test]
    public function pruning_removes_stale_agent_conversations_and_preserves_recent_ones(): void
    {
        if (! Schema::hasTable('agent_conversations') || ! Schema::hasTable('agent_conversation_messages')) {
            $this->markTestSkipped('Agent conversation tables are not present in this schema.');
        }

        $staleConversationId = (string) Str::uuid();
        $freshConversationId = (string) Str::uuid();

        DB::table('agent_conversations')->insert([
            [
                'id' => $staleConversationId,
                'participant_type' => null,
                'participant_id' => null,
                'title' => 'Stale Conversation',
                'created_at' => now()->subDays(60),
                'updated_at' => now()->subDays(45),
            ],
            [
                'id' => $freshConversationId,
                'participant_type' => null,
                'participant_id' => null,
                'title' => 'Fresh Conversation',
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDay(),
            ],
        ]);

        DB::table('agent_conversation_messages')->insert([
            [
                'id' => (string) Str::uuid(),
                'conversation_id' => $staleConversationId,
                'participant_type' => null,
                'participant_id' => null,
                'agent' => 'test_agent',
                'role' => 'user',
                'content' => 'Old prompt',
                'attachments' => '[]',
                'tool_calls' => '[]',
                'tool_results' => '[]',
                'usage' => '{}',
                'meta' => '{}',
                'approval_state' => null,
                'created_at' => now()->subDays(45),
                'updated_at' => now()->subDays(45),
            ],
            [
                'id' => (string) Str::uuid(),
                'conversation_id' => $freshConversationId,
                'participant_type' => null,
                'participant_id' => null,
                'agent' => 'test_agent',
                'role' => 'user',
                'content' => 'Recent prompt',
                'attachments' => '[]',
                'tool_calls' => '[]',
                'tool_results' => '[]',
                'usage' => '{}',
                'meta' => '{}',
                'approval_state' => null,
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ],
        ]);

        Configuration::updateOrCreate(
            ['configuration_token' => 'agent_conversations_retention_days'],
            ['configuration_payload' => '30']
        );

        $summary = app(DatabaseHealthService::class)->runPruning();

        $this->assertGreaterThanOrEqual(1, $summary['agent_conversations_pruned']);
        $this->assertGreaterThanOrEqual(1, $summary['agent_messages_pruned']);
        $this->assertDatabaseMissing('agent_conversations', ['id' => $staleConversationId]);
        $this->assertDatabaseMissing('agent_conversation_messages', ['conversation_id' => $staleConversationId]);
        $this->assertDatabaseHas('agent_conversations', ['id' => $freshConversationId]);
        $this->assertDatabaseHas('agent_conversation_messages', ['conversation_id' => $freshConversationId]);
    }

    #[Test]
    public function pruning_skips_database_cache_and_session_tables_when_redis_drivers_are_active_and_respects_24h_throttle(): void
    {
        config([
            'cache.default' => 'redis',
            'cache.stores.redis.driver' => 'redis',
            'session.driver' => 'redis',
        ]);

        $service = app(DatabaseHealthService::class);
        $this->assertFalse($service->isDatabaseCacheDriver());
        $this->assertFalse($service->isDatabaseSessionDriver());

        $summary = $service->runPruning();
        $this->assertTrue($summary['skipped_database_cache']);
        $this->assertTrue($summary['skipped_database_sessions']);

        // Switch cache back to array store to test the 24-hour lazy throttle
        config(['cache.default' => 'array']);

        $firstRun = $service->maybeRunDailyPruning();
        $this->assertTrue($firstRun['ran']);

        $secondRun = $service->maybeRunDailyPruning();
        $this->assertFalse($secondRun['ran']);
        $this->assertSame('cached_within_24h', $secondRun['reason']);
    }

    #[Test]
    public function command_centre_and_global_configurations_integrate_database_health_and_clamping(): void
    {
        $admin = User::factory()->webmaster()->create();

        // 1. Clamp extreme values via Global Configurations update endpoint
        $this->actingAs($admin)
            ->postJson('/admin/configurations/update', [
                'settings' => [
                    'db_space_cap_mb' => '10',
                    'folio_revisions_max_per_folio' => '9999',
                    'agent_conversations_retention_days' => '-5',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('50', Configuration::where('configuration_token', 'db_space_cap_mb')->value('configuration_payload'));
        $this->assertSame('500', Configuration::where('configuration_token', 'folio_revisions_max_per_folio')->value('configuration_payload'));
        $this->assertSame('0', Configuration::where('configuration_token', 'agent_conversations_retention_days')->value('configuration_payload'));

        // 2. Verify Command Centre JSON payload includes databaseHealth using the clamped cap
        $response = $this->actingAs($admin)
            ->getJson('/admin/command-centre')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.databaseHealth.cap_mb', 50);

        $this->assertIsArray($response->json('data.databaseHealth.top_tables'));
    }
}