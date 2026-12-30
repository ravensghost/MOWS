<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Bulletin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\BulletinController
 * <-> resources/views/admin/bulletins.blade.php,
 * covering hub rendering, Bulletin CRUD with write-time HTML sanitisation,
 * 422 validation guards, and 401/403 clearance boundaries.
 */
class BulletinControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_view_the_bulletins_hub(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/bulletins')
            ->assertOk();
    }

    #[Test]
    public function admin_can_publish_update_and_delete_a_station_bulletin_with_html_sanitisation(): void
    {
        $admin = User::factory()->webmaster()->create();

        // 1. Publish Bulletin (verifying write-time XSS stripping)
        $createResponse = $this->actingAs($admin)->postJson('/admin/bulletins', [
            'bulletin_title' => 'Fleet Directive Alpha',
            'bulletin_text' => '<p>All personnel are instructed to report to designated stations.</p><script>alert(1)</script>',
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $bulletinId = (int) $createResponse->json('data.id');
        $bulletin = Bulletin::findOrFail($bulletinId);

        $this->assertDatabaseHas('bulletins', [
            'id' => $bulletinId,
            'bulletin_title' => 'Fleet Directive Alpha',
            'user_id' => $admin->id,
        ]);
        $this->assertNotNull($bulletin->published_at);
        $this->assertStringContainsString('All personnel are instructed to report to designated stations.', (string) $bulletin->bulletin_text);
        $this->assertStringNotContainsString('<script>', (string) $bulletin->bulletin_text);

        // 2. Update Bulletin
        $this->actingAs($admin)->putJson("/admin/bulletins/{$bulletinId}", [
            'bulletin_title' => 'Fleet Directive Alpha (Amended)',
            'bulletin_text' => '<p>Updated muster orders for all duty shifts.</p><img src="x" onerror="alert(2)">',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $bulletin->refresh();
        $this->assertSame('Fleet Directive Alpha (Amended)', $bulletin->bulletin_title);
        $this->assertStringContainsString('Updated muster orders for all duty shifts.', (string) $bulletin->bulletin_text);
        $this->assertStringNotContainsString('onerror', strtolower((string) $bulletin->bulletin_text));

        // 3. Delete Bulletin
        $this->actingAs($admin)->deleteJson("/admin/bulletins/{$bulletinId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('bulletins', ['id' => $bulletinId]);
    }

    #[Test]
    public function store_and_update_reject_invalid_bulletin_payloads_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $bulletin = Bulletin::create([
            'bulletin_title' => 'Existing Bulletin',
            'bulletin_text' => '<p>Existing body.</p>',
            'user_id' => $admin->id,
            'published_at' => now(),
        ]);

        $this->actingAs($admin)->postJson('/admin/bulletins', [
            'bulletin_title' => '',
            'bulletin_text' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['bulletin_title', 'bulletin_text']);

        $this->actingAs($admin)->putJson("/admin/bulletins/{$bulletin->id}", [
            'bulletin_title' => '',
            'bulletin_text' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['bulletin_title', 'bulletin_text']);
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_bulletins(): void
    {
        $member = User::factory()->member()->create();

        $bulletin = Bulletin::create([
            'bulletin_title' => 'Protected Bulletin',
            'bulletin_text' => '<p>Staff announcement.</p>',
            'user_id' => $member->id,
            'published_at' => now(),
        ]);

        $this->actingAs($member)->get('/admin/bulletins')->assertForbidden();
        $this->actingAs($member)->postJson('/admin/bulletins', [
            'bulletin_title' => 'Unauthorised Bulletin',
            'bulletin_text' => 'Should be blocked.',
        ])->assertForbidden();
        $this->actingAs($member)->putJson("/admin/bulletins/{$bulletin->id}", [
            'bulletin_title' => 'Tampered Bulletin',
            'bulletin_text' => 'Should be blocked.',
        ])->assertForbidden();
        $this->actingAs($member)->deleteJson("/admin/bulletins/{$bulletin->id}")->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/bulletins')->assertRedirect('/login');
        $this->postJson('/admin/bulletins', [
            'bulletin_title' => 'Guest Bulletin',
            'bulletin_text' => 'Should be blocked.',
        ])->assertUnauthorized();
        $this->putJson("/admin/bulletins/{$bulletin->id}", [
            'bulletin_title' => 'Guest Edit',
            'bulletin_text' => 'Should be blocked.',
        ])->assertUnauthorized();
        $this->deleteJson("/admin/bulletins/{$bulletin->id}")->assertUnauthorized();
    }
}
