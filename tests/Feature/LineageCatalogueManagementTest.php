<?php

namespace Tests\Feature;

use App\Models\LineageCatalogue;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for LineageCatalogue CRUD, 8-digit hex skin tints,
 * visual/negative trait prompts, overlay asset JSON decoding, and access clearance guards.
 */
class LineageCatalogueManagementTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function admin_can_create_a_lineage_catalogue_with_skin_tint_prompts_and_overlay_array(): void
    {
        $admin = User::factory()->webmaster()->create();

        $overlayAssets = [
            'ears' => '/images/lineages/andorian_antennae.svg',
            'markings' => '/images/lineages/andorian_frost.png',
        ];

        $response = $this->actingAs($admin)->postJson('/admin/lineage-catalogues', [
            'lineage_title' => 'Andorian',
            'lineage_synopsis' => 'Subterranean ice-moon species with cranial antennae.',
            'visual_trait_prompt' => 'blue skin, white hair, twin cranial antennae',
            'negative_visual_trait_prompt' => 'pointed ears, forehead ridges',
            'default_skin_tint_hex' => '#3B82F6FF',
            'overlay_assets_json' => $overlayAssets,
            'is_playable' => true,
            'is_visible' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.lineage_title', 'Andorian')
            ->assertJsonPath('data.default_skin_tint_hex', '#3B82F6FF');

        $lineage = LineageCatalogue::findOrFail($response->json('data.id'));

        $this->assertDatabaseHas('lineage_catalogues', [
            'id' => $lineage->id,
            'lineage_title' => 'Andorian',
            'default_skin_tint_hex' => '#3B82F6FF',
            'is_playable' => 1,
            'is_visible' => 1,
        ]);

        $this->assertSame($overlayAssets, $lineage->overlay_assets_json);
        $this->assertSame('blue skin, white hair, twin cranial antennae', $lineage->visual_trait_prompt);
        $this->assertSame('pointed ears, forehead ridges', $lineage->negative_visual_trait_prompt);
    }

    #[Test]
    public function admin_can_update_a_lineage_catalogue_using_a_json_string_overlay_manifest(): void
    {
        $admin = User::factory()->webmaster()->create();

        $lineage = LineageCatalogue::create([
            'lineage_title' => 'Trill',
            'lineage_synopsis' => 'Symbiotic humanoid species.',
            'default_skin_tint_hex' => '#E5C3A6FF',
            'overlay_assets_json' => ['spots' => '/images/lineages/trill_spots_v1.svg'],
            'is_playable' => true,
            'is_visible' => true,
        ]);

        $updatedOverlay = ['spots' => '/images/lineages/trill_spots_v2.svg'];

        $response = $this->actingAs($admin)->putJson("/admin/lineage-catalogues/{$lineage->id}", [
            'lineage_title' => 'Joined Trill',
            'lineage_synopsis' => 'Host joined with a centuries-old symbiont.',
            'visual_trait_prompt' => 'leopard-like spots running down temples and neck',
            'negative_visual_trait_prompt' => 'cranial ridges',
            'default_skin_tint_hex' => '#D8B294FF',
            'overlay_assets_json' => json_encode($updatedOverlay),
            'is_playable' => false,
            'is_visible' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.lineage_title', 'Joined Trill');

        $fresh = $lineage->fresh();

        $this->assertSame('Joined Trill', $fresh->lineage_title);
        $this->assertSame('#D8B294FF', $fresh->default_skin_tint_hex);
        $this->assertSame($updatedOverlay, $fresh->overlay_assets_json);
        $this->assertFalse($fresh->is_playable);
        $this->assertTrue($fresh->is_visible);
    }

    #[Test]
    public function admin_can_delete_a_lineage_catalogue(): void
    {
        $admin = User::factory()->webmaster()->create();

        $lineage = LineageCatalogue::create([
            'lineage_title' => 'Obsolete Lineage',
            'is_playable' => false,
            'is_visible' => false,
        ]);

        $response = $this->actingAs($admin)->deleteJson("/admin/lineage-catalogues/{$lineage->id}");

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('lineage_catalogues', [
            'id' => $lineage->id,
        ]);
    }

    #[Test]
    public function store_rejects_missing_title_or_oversized_hex_tint(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/lineage-catalogues', [
            'lineage_title' => '',
            'default_skin_tint_hex' => '#1234567890',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['lineage_title', 'default_skin_tint_hex']);
    }

    #[Test]
    public function standard_user_cannot_create_update_or_delete_lineage_catalogues(): void
    {
        $member = User::factory()->member()->create();

        $lineage = LineageCatalogue::create([
            'lineage_title' => 'Protected Lineage',
            'is_playable' => true,
            'is_visible' => true,
        ]);

        $this->actingAs($member)->postJson('/admin/lineage-catalogues', [
            'lineage_title' => 'Unauthorised Lineage',
        ])->assertForbidden();

        $this->actingAs($member)->putJson("/admin/lineage-catalogues/{$lineage->id}", [
            'lineage_title' => 'Tampered Lineage',
        ])->assertForbidden();

        $this->actingAs($member)->deleteJson("/admin/lineage-catalogues/{$lineage->id}")
            ->assertForbidden();
    }

    #[Test]
    public function guest_cannot_manage_lineage_catalogues(): void
    {
        $lineage = LineageCatalogue::create([
            'lineage_title' => 'Guest Protected Lineage',
            'is_playable' => true,
            'is_visible' => true,
        ]);

        $this->postJson('/admin/lineage-catalogues', [
            'lineage_title' => 'Guest Lineage',
        ])->assertUnauthorized();

        $this->putJson("/admin/lineage-catalogues/{$lineage->id}", [
            'lineage_title' => 'Guest Edit',
        ])->assertUnauthorized();

        $this->deleteJson("/admin/lineage-catalogues/{$lineage->id}")
            ->assertUnauthorized();
    }
}
