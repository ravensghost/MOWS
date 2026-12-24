<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Consolidated feature tests for Book page creation, Bulletin publishing,
 * ChronologicalEngine configuration, and admin access clearance guards.
 */
class PublicationAndChronologyTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function admin_can_create_a_book_with_a_normalised_public_url(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/books', [
            'book_title' => 'Operation Vanguard',
            'book_url' => 'operations/vanguard',
            'is_published' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.book_url', '/operations/vanguard');

        $this->assertDatabaseHas('books', [
            'book_title' => 'Operation Vanguard',
            'book_url' => '/operations/vanguard',
        ]);
    }

    #[Test]
    public function admin_can_publish_a_station_bulletin(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/bulletins', [
            'bulletin_title' => 'Fleet Directive Alpha',
            'bulletin_text' => 'All personnel are instructed to report to designated stations.',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('bulletins', [
            'bulletin_title' => 'Fleet Directive Alpha',
            'bulletin_text' => 'All personnel are instructed to report to designated stations.',
            'user_id' => $admin->id,
        ]);
    }

    #[Test]
    public function admin_can_create_a_chronological_engine(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/chronological-engines', [
            'engine_title' => 'Stardate Standard',
            'date_prefix' => 'SD',
            'calculation_algorithm' => 'fractional',
            'base_earth_year' => 2387,
            'temporal_multiplier' => 1000,
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('chronological_engines', [
            'engine_title' => 'Stardate Standard',
            'date_prefix' => 'SD',
            'calculation_algorithm' => 'fractional',
            'temporal_multiplier' => 1000,
        ]);
    }

    #[Test]
    public function standard_user_cannot_manage_books_bulletins_or_chronological_engines(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/admin/books', [
            'book_title' => 'Unauthorised Book',
            'book_url' => 'unauthorised/book',
            'is_published' => true,
        ])->assertForbidden();

        $this->actingAs($member)->postJson('/admin/bulletins', [
            'bulletin_title' => 'Unauthorised Bulletin',
            'bulletin_text' => 'Should be blocked.',
        ])->assertForbidden();

        $this->actingAs($member)->postJson('/admin/chronological-engines', [
            'engine_title' => 'Unauthorised Clock',
            'date_prefix' => 'UC',
            'calculation_algorithm' => 'fractional',
            'base_earth_year' => 2387,
            'temporal_multiplier' => 1000,
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_manage_books_bulletins_or_chronological_engines(): void
    {
        $this->postJson('/admin/books', [
            'book_title' => 'Guest Book',
            'book_url' => 'guest/book',
        ])->assertUnauthorized();

        $this->postJson('/admin/bulletins', [
            'bulletin_title' => 'Guest Bulletin',
            'bulletin_text' => 'Should be blocked.',
        ])->assertUnauthorized();

        $this->postJson('/admin/chronological-engines', [
            'engine_title' => 'Guest Clock',
            'date_prefix' => 'GC',
            'calculation_algorithm' => 'fractional',
        ])->assertUnauthorized();
    }
}
