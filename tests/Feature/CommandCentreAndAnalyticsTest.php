<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackBookHits;
use App\Models\Assignment;
use App\Models\AuthorLedger;
use App\Models\Configuration;
use App\Models\Division;
use App\Models\Folio;
use App\Models\Persona;
use App\Models\PublicationState;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for CommandCentreController metrics, TrackBookHits middleware,
 * and player check-in ping dispatches.
 */
class CommandCentreAndAnalyticsTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function admin_can_load_command_centre_metrics_with_inactivity_loa_and_writing_scoreboard(): void
    {
        $admin = User::factory()->webmaster()->create();

        // Set a deterministic 30-day inactivity threshold
        Configuration::updateOrCreate(
            ['configuration_token' => 'inactivity_threshold_days'],
            ['configuration_payload' => '30']
        );

        // 1. Inactive member (last login 45 days ago, not on LOA)
        $inactiveMember = User::factory()->member()->create([
            'name' => 'Inactive Writer ' . uniqid(),
            'last_login_at' => now()->subDays(45),
        ]);

        // 2. Member on Extended LOA (return date 45 days in the future -> ELOA, not flagged inactive)
        $eloaMember = User::factory()->member()->create([
            'name' => 'ELOA Writer ' . uniqid(),
            'is_on_loa' => true,
            'loa_return_date' => now()->addDays(45)->toDateString(),
            'last_login_at' => now()->subDays(40),
        ]);

        // 3. Active writer with monthly AuthorLedger word count
        $activeWriter = User::factory()->member()->create([
            'name' => 'Active Scribe ' . uniqid(),
            'last_login_at' => now(),
        ]);

        $division = Division::create([
            'division_title' => 'Analytics Division ' . uniqid(),
            'division_base_colour' => '#3B82F6FF',
            'division_sort_order' => 1,
            'is_visible' => true,
        ]);

        $assignment = Assignment::create([
            'division_id' => $division->id,
            'assignment_title' => 'Bridge Officer',
            'maximum_occupants' => 3,
            'is_recruitment_open' => true,
            'assignment_sort_order' => 1,
            'is_visible' => true,
        ]);

        $persona = Persona::create([
            'user_id' => $activeWriter->id,
            'assignment_id' => $assignment->id,
            'persona_mode' => 'PC',
            'persona_name' => 'Lieutenant Veren ' . uniqid(),
            'persona_status' => 'active',
        ]);

        $shelf = Shelf::create([
            'shelf_title' => 'Metrics Shelf ' . uniqid(),
            'shelf_sort_order' => 1,
        ]);

        $state = PublicationState::firstOrCreate(
            ['state_token' => 'active'],
            ['state_title' => 'Active', 'state_sort_order' => 1]
        );

        $volume = Volume::create([
            'shelf_id' => $shelf->id,
            'publication_state_id' => $state->id,
            'volume_title' => 'Metrics Volume',
            'volume_sort_order' => 1,
        ]);

        $folio = Folio::create([
            'volume_id' => $volume->id,
            'user_id' => $activeWriter->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'folio_title' => 'Monthly Word Count Entry',
            'ic_day' => 1,
            'ic_time' => '1000',
            'scene_location' => 'Astrometrics',
            'content_tier_l' => 1,
            'content_tier_s' => 1,
            'content_tier_v' => 1,
            'folio_text' => '<p>Detailed mission report.</p>',
            'folio_status' => 'published',
        ]);

        AuthorLedger::create([
            'folio_id' => $folio->id,
            'user_id' => $activeWriter->id,
            'contribution_word_count' => 842,
        ]);

        $response = $this->actingAs($admin)->getJson('/admin/command-centre');

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.inactivityThresholdDays', 30);

        $data = $response->json('data');

        $this->assertGreaterThanOrEqual(2, (int) $data['openPositions']);
        $this->assertGreaterThanOrEqual(1, (int) $data['flaggedInactiveCount']);
        $this->assertGreaterThanOrEqual(1, (int) $data['loaCount']);

        // Verify inactive member is flagged
        $inactiveRow = collect($data['playerActivity'])->firstWhere('id', $inactiveMember->id);
        $this->assertNotNull($inactiveRow);
        $this->assertTrue($inactiveRow['is_inactive']);

        // Verify ELOA member is classified as ELOA and protected from inactivity flagging
        $eloaRow = collect($data['loaPlayers'])->firstWhere('id', $eloaMember->id);
        $this->assertNotNull($eloaRow);
        $this->assertSame('ELOA', $eloaRow['leave_type']);

        $eloaActivityRow = collect($data['playerActivity'])->firstWhere('id', $eloaMember->id);
        $this->assertNotNull($eloaActivityRow);
        $this->assertFalse($eloaActivityRow['is_inactive']);

        // Verify monthly AuthorLedger scoreboard includes activeWriter's 842 words
        $metricRow = collect($data['currentMonthMetrics'])->firstWhere('user_name', $activeWriter->name);
        $this->assertNotNull($metricRow);
        $this->assertSame(842, (int) $metricRow['total_words']);
    }

    #[Test]
    public function admin_can_dispatch_inactivity_and_loa_check_in_pings(): void
    {
        $admin = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create([
            'name' => 'Ping Target ' . uniqid(),
        ]);

        $inactivityResponse = $this->actingAs($admin)->postJson("/admin/users/{$member->id}/ping", [
            'context' => 'inactivity',
            'note' => 'Hope all is well — let us know when you can rejoin.',
        ]);

        $inactivityResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $member->id);

        $this->assertStringContainsString($member->name, (string) $inactivityResponse->json('message'));

        $loaResponse = $this->actingAs($admin)->postJson("/admin/users/{$member->id}/ping", [
            'context' => 'loa',
            'note' => 'Checking in on your expected return date.',
        ]);

        $loaResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $member->id);
    }

    #[Test]
    public function ping_player_rejects_invalid_context_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create();

        $this->actingAs($admin)->postJson("/admin/users/{$member->id}/ping", [
            'context' => 'invalid_context',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['context']);
    }

    #[Test]
    public function track_book_hits_middleware_flashes_asset_and_query_counts_when_debug_is_enabled(): void
    {
        config(['app.debug' => true]);
        session()->forget('debug_hits');

        $html = <<<'HTML'
<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="/css/visual.css">
    <link rel="stylesheet" href="/css/layout.css">
    <script src="/js/app.js"></script>
</head>
<body>
    <img src="/images/one.png" alt="One">
    <img src="/images/two.png" alt="Two">
    <img src="/images/three.png" alt="Three">
</body>
</html>
HTML;

        $middleware = new TrackBookHits();
        $request = Request::create('/test-book', 'GET');

        $response = $middleware->handle($request, fn (): Response => new Response($html, 200));

        $this->assertSame(200, $response->getStatusCode());

        $hits = session()->get('debug_hits');
        $this->assertIsArray($hits);
        $this->assertSame(2, $hits['css']);
        $this->assertSame(1, $hits['js']);
        $this->assertSame(3, $hits['images']);
        $this->assertSame(7, $hits['total_hits']);
        $this->assertArrayHasKey('queries', $hits);
    }

    #[Test]
    public function track_book_hits_middleware_skips_flashing_when_debug_is_disabled_or_request_expects_json(): void
    {
        $middleware = new TrackBookHits();

        // Debug disabled -> no flash
        config(['app.debug' => false]);
        session()->forget('debug_hits');

        $htmlRequest = Request::create('/test-book', 'GET');
        $middleware->handle($htmlRequest, fn (): Response => new Response('<img src="/a.png">', 200));
        $this->assertNull(session()->get('debug_hits'));

        // Debug enabled + JSON request -> no flash
        config(['app.debug' => true]);
        session()->forget('debug_hits');

        $jsonRequest = Request::create('/api/test', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $middleware->handle($jsonRequest, fn (): Response => new Response('{"status":"success"}', 200));
        $this->assertNull(session()->get('debug_hits'));
    }

    #[Test]
    public function standard_user_cannot_access_command_centre_or_ping_players(): void
    {
        $member = User::factory()->member()->create();
        $target = User::factory()->member()->create();

        $this->actingAs($member)->getJson('/admin/command-centre')
            ->assertForbidden();

        $this->actingAs($member)->postJson("/admin/users/{$target->id}/ping", [
            'context' => 'inactivity',
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_access_command_centre_or_ping_players(): void
    {
        $target = User::factory()->member()->create();

        $this->getJson('/admin/command-centre')
            ->assertUnauthorized();

        $this->postJson("/admin/users/{$target->id}/ping", [
            'context' => 'inactivity',
        ])->assertUnauthorized();
    }
    #[Test]
    public function track_book_hits_injects_live_footer_telemetry_when_debug_is_enabled(): void
    {
        config(['app.debug' => true]);

        $middleware = new \App\Http\Middleware\TrackBookHits();
        $request = \Illuminate\Http\Request::create('/test-footer', 'GET');
        $html = '<html><head><link rel="stylesheet" href="/a.css"></head><body><footer>'
            . \App\Http\Middleware\TrackBookHits::PLACEHOLDER
            . '</footer></body></html>';

        $response = $middleware->handle($request, fn () => response($html, 200));

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString(\App\Http\Middleware\TrackBookHits::PLACEHOLDER, $body);
        $this->assertStringContainsString('Est. Hits:', $body);
        $this->assertStringContainsString('CSS: 1', $body);
    }

    #[Test]
    public function track_book_hits_suppresses_telemetry_completely_when_debug_is_disabled(): void
    {
        config(['app.debug' => false]);
        session()->forget('debug_hits');

        $middleware = new \App\Http\Middleware\TrackBookHits();
        $request = \Illuminate\Http\Request::create('/test-footer-prod', 'GET');
        $html = '<html><body><footer>' . \App\Http\Middleware\TrackBookHits::PLACEHOLDER . '</footer></body></html>';

        $response = $middleware->handle($request, fn () => response($html, 200));

        $this->assertNull(session()->get('debug_hits'));
        $this->assertStringNotContainsString('Est. Hits:', (string) $response->getContent());
    }
}