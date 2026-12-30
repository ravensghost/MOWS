<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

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
 * 1:1 Feature tests for Admin\VolumeReviewController
 * <-> resources/views/admin/volume_reviews.blade.php,
 * covering deduplicated participant discovery, bulk IC/OOC ChronologicalRegister
 * milestone issuance, default payload handling, validation, and 401/403 clearance guards.
 */
class VolumeReviewControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * Create a standard Shelf, PublicationState, and Volume fixture.
     */
    private function createTestVolume(string $title = 'Operation Horizon', ?string $synopsis = 'Deep-space reconnaissance arc.'): Volume
    {
        $shelf = Shelf::create([
            'shelf_title' => 'Review Test Shelf',
            'shelf_sort_order' => 1,
        ]);

        $state = PublicationState::firstOrCreate(
            ['state_token' => 'active'],
            [
                'state_title' => 'Active',
                'state_sort_order' => 1,
            ]
        );

        return Volume::create([
            'shelf_id' => $shelf->id,
            'publication_state_id' => $state->id,
            'volume_title' => $title,
            'volume_synopsis' => $synopsis,
            'volume_sort_order' => 1,
        ]);
    }

    /**
     * Create a Folio inside the given Volume authored by the given User/Persona.
     */
    private function createFolio(Volume $volume, User $author, Persona $persona, string $title = 'Opening Scene'): Folio
    {
        return Folio::create([
            'volume_id' => $volume->id,
            'user_id' => $author->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'folio_title' => $title,
            'ic_day' => 1,
            'ic_time' => '0900',
            'scene_location' => 'Main Bridge',
            'content_tier_l' => 1,
            'content_tier_s' => 1,
            'content_tier_v' => 1,
            'folio_text' => '<p>Mission log entry.</p>',
            'folio_status' => 'published',
        ]);
    }

    #[Test]
    public function admin_can_load_volume_review_modal_with_deduplicated_persona_and_author_recipients(): void
    {
        $admin = User::factory()->webmaster()->create();
        $writerA = User::factory()->member()->create();
        $writerB = User::factory()->member()->create();

        $personaA = Persona::create([
            'user_id' => $writerA->id,
            'persona_name' => 'Commander Vance',
            'persona_status' => 'active',
        ]);
        $personaB = Persona::create([
            'user_id' => $writerB->id,
            'persona_name' => 'Lieutenant Solis',
            'persona_status' => 'active',
        ]);

        $volume = $this->createTestVolume();

        $folio1 = $this->createFolio($volume, $writerA, $personaA, 'Act I');
        $folio1->personae()->attach([$personaA->id, $personaB->id]);

        // Second folio repeats personaA and writerA to verify deduplication.
        $folio2 = $this->createFolio($volume, $writerA, $personaA, 'Act II');
        $folio2->personae()->attach([$personaA->id]);

        $response = $this->actingAs($admin)->getJson("/admin/volumes/{$volume->id}/review");

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.volume_id', $volume->id)
            ->assertJsonPath('data.volume_title', 'Operation Horizon');

        $recipients = collect($response->json('data.recipients'));

        // Expect 2 unique character recipients (personaA, personaB) + 1 unique user recipient (writerA).
        $this->assertCount(3, $recipients);
        $this->assertTrue($recipients->contains(fn (array $r): bool => $r['type'] === 'character' && $r['id'] === $personaA->id));
        $this->assertTrue($recipients->contains(fn (array $r): bool => $r['type'] === 'character' && $r['id'] === $personaB->id));
        $this->assertTrue($recipients->contains(fn (array $r): bool => $r['type'] === 'user' && $r['id'] === $writerA->id));
    }

    #[Test]
    public function admin_can_issue_bulk_ic_and_ooc_chronological_register_milestones(): void
    {
        $admin = User::factory()->webmaster()->create();
        $player = User::factory()->member()->create();
        $coWriter = User::factory()->member()->create();

        $persona = Persona::create([
            'user_id' => $player->id,
            'persona_name' => 'Captain Kael',
            'persona_status' => 'active',
        ]);

        $volume = $this->createTestVolume();

        $response = $this->actingAs($admin)->postJson("/admin/volumes/{$volume->id}/review", [
            'register_event_mode' => 'commendation',
            'chronicle_text' => 'Completed Operation Horizon with distinction.',
            'recipients' => [
                ['type' => 'character', 'id' => $persona->id],
                ['type' => 'user', 'id' => $coWriter->id],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertCount(2, $response->json('data'));

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => $persona->id,
            'user_id' => $player->id,
            'authorising_user_id' => $admin->id,
            'scope_target' => 'IC',
            'register_event_mode' => 'commendation',
            'chronicle_text' => 'Completed Operation Horizon with distinction.',
        ]);

        $this->assertDatabaseHas('chronological_registers', [
            'persona_id' => null,
            'user_id' => $coWriter->id,
            'authorising_user_id' => $admin->id,
            'scope_target' => 'OOC',
            'register_event_mode' => 'commendation',
            'chronicle_text' => 'Completed Operation Horizon with distinction.',
        ]);
    }

    #[Test]
    public function store_defaults_to_milestone_mode_and_volume_title_when_optional_fields_are_omitted(): void
    {
        $admin = User::factory()->webmaster()->create();
        $player = User::factory()->member()->create();

        $volume = $this->createTestVolume('The Frontier Mandate', null);

        $response = $this->actingAs($admin)->postJson("/admin/volumes/{$volume->id}/review", [
            'recipients' => [
                ['type' => 'user', 'id' => $player->id],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('chronological_registers', [
            'user_id' => $player->id,
            'authorising_user_id' => $admin->id,
            'scope_target' => 'OOC',
            'register_event_mode' => 'milestone',
            'chronicle_text' => 'The Frontier Mandate',
        ]);
    }

    #[Test]
    public function store_rejects_invalid_event_mode_or_recipient_payload(): void
    {
        $admin = User::factory()->webmaster()->create();
        $volume = $this->createTestVolume();

        $response = $this->actingAs($admin)->postJson("/admin/volumes/{$volume->id}/review", [
            'register_event_mode' => 'invalid_mode',
            'recipients' => [
                ['type' => 'unknown_type', 'id' => 'not-an-int'],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'register_event_mode',
                'recipients.0.id',
                'recipients.0.type',
            ]);
    }

    #[Test]
    public function standard_user_and_guest_cannot_access_volume_review_or_issue_milestones(): void
    {
        $member = User::factory()->member()->create();
        $volume = $this->createTestVolume();

        $this->actingAs($member)->getJson("/admin/volumes/{$volume->id}/review")
            ->assertForbidden();

        $this->actingAs($member)->postJson("/admin/volumes/{$volume->id}/review", [
            'recipients' => [
                ['type' => 'user', 'id' => $member->id],
            ],
        ])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->getJson("/admin/volumes/{$volume->id}/review")
            ->assertUnauthorized();

        $this->postJson("/admin/volumes/{$volume->id}/review", [
            'recipients' => [],
        ])->assertUnauthorized();
    }
}
