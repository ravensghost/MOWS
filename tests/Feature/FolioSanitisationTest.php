<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Folio;
use App\Models\Persona;
use App\Models\PublicationState;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for Folio write-time HTML sanitisation, XSS/JavaScript URL stripping,
 * guest authentication guards, and empty-payload validation.
 */
class FolioSanitisationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * Create a standard Shelf, PublicationState, and Volume fixture for Folio authoring tests.
     */
    private function createTestVolume(): Volume
    {
        $shelf = Shelf::create([
            'shelf_title' => 'Test Shelf',
            'shelf_sort_order' => 1,
        ]);

        $publicationState = PublicationState::firstOrCreate(
            ['state_token' => 'active'],
            [
                'state_title' => 'Active',
                'state_sort_order' => 1,
            ]
        );

        return Volume::create([
            'shelf_id' => $shelf->id,
            'publication_state_id' => $publicationState->id,
            'volume_title' => 'Test Volume',
            'volume_sort_order' => 1,
        ]);
    }

    #[Test]
    public function folio_content_is_sanitised_before_it_is_saved(): void
    {
        $user = User::factory()->member()->create();
        $persona = Persona::create([
            'user_id' => $user->id,
            'persona_name' => 'Writer Persona',
            'persona_status' => 'active',
        ]);
        $volume = $this->createTestVolume();

        $maliciousContent = "<script>alert('xss_attack');</script><p>Safe story paragraph text.</p>";

        $response = $this->actingAs($user)->postJson('/folios', [
            'volume_id' => $volume->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'ic_day' => 1,
            'ic_time' => '0800',
            'scene_location' => 'Bridge Hub',
            'content_tier_l' => 1,
            'content_tier_s' => 1,
            'content_tier_v' => 1,
            'folio_text' => $maliciousContent,
            'folio_status' => 'draft',
        ]);

        $response->assertOk();

        $folio = Folio::findOrFail($response->json('data.id'));

        $this->assertDatabaseHas('folios', [
            'id' => $folio->id,
            'volume_id' => $volume->id,
            'folio_status' => 'draft',
        ]);

        $this->assertStringNotContainsString('<script>', $folio->folio_text);
        $this->assertStringContainsString('<p>Safe story paragraph text.</p>', $folio->folio_text);
    }

    #[Test]
    public function folio_inline_event_handlers_and_javascript_urls_are_stripped(): void
    {
        $user = User::factory()->member()->create();
        $persona = Persona::create([
            'user_id' => $user->id,
            'persona_name' => 'Sanitisation Persona',
            'persona_status' => 'active',
        ]);
        $volume = $this->createTestVolume();

        $dirtyContent = '<p onclick="steal()"><strong>Bold entry</strong> and '
            . '<a href="javascript:alert(1)">unsafe link</a></p>'
            . '<blockquote><p>Valid quote block.</p></blockquote>';

        $response = $this->actingAs($user)->postJson('/folios', [
            'volume_id' => $volume->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'ic_day' => 2,
            'ic_time' => '1430',
            'scene_location' => 'Archive Deck',
            'content_tier_l' => 1,
            'content_tier_s' => 1,
            'content_tier_v' => 1,
            'folio_text' => $dirtyContent,
            'folio_status' => 'draft',
        ]);

        $response->assertOk();

        $folio = Folio::findOrFail($response->json('data.id'));

        $this->assertStringNotContainsString('onclick', $folio->folio_text);
        $this->assertStringNotContainsString('javascript:', $folio->folio_text);
        $this->assertStringContainsString('<strong>Bold entry</strong>', $folio->folio_text);
        $this->assertStringContainsString('<blockquote><p>Valid quote block.</p></blockquote>', $folio->folio_text);
    }

    #[Test]
    public function guest_cannot_create_or_save_a_folio(): void
    {
        $response = $this->postJson('/folios', [
            'folio_text' => '<p>Unauthenticated draft.</p>',
        ]);

        $response->assertUnauthorized();
    }

    #[Test]
    public function folio_creation_returns_validation_error_for_empty_payload(): void
    {
        $user = User::factory()->member()->create();

        $response = $this->actingAs($user)->postJson('/folios', []);

        $response->assertStatus(422);
    }
}