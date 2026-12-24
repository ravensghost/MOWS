<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Distinction;
use App\Models\DistinctionCatalogue;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hub-anchored Feature tests for Admin\DistinctionController and Admin\DistinctionCatalogueController
 * <-> resources/views/admin/distinctions.blade.php,
 * covering hub rendering, distinction image listing, Distinction & Catalogue CRUD,
 * synopsis normalisation, 422 validation guards, and 401/403 clearance boundaries.
 */
class DistinctionControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_view_the_distinctions_hub_and_list_distinction_images(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/distinctions')
            ->assertOk();

        $this->actingAs($admin)
            ->getJson('/admin/distinctions/images')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['images', 'active_skin'],
                'redirect',
            ]);
    }

    #[Test]
    public function admin_can_create_update_and_delete_a_distinction_catalogue(): void
    {
        $admin = User::factory()->webmaster()->create();

        // 1. Create Distinction Catalogue
        $createResponse = $this->actingAs($admin)->postJson('/admin/distinctions/catalogues', [
            'catalogue_title' => 'Fleet Citations ' . uniqid(),
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $catalogueId = (int) $createResponse->json('data.id');

        $this->assertDatabaseHas('distinction_catalogues', [
            'id' => $catalogueId,
        ]);

        // 2. Update Distinction Catalogue
        $this->actingAs($admin)->putJson("/admin/distinctions/catalogues/{$catalogueId}", [
            'catalogue_title' => 'Sector Commendations',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('distinction_catalogues', [
            'id' => $catalogueId,
            'catalogue_title' => 'Sector Commendations',
        ]);

        // 3. Delete Distinction Catalogue
        $this->actingAs($admin)->deleteJson("/admin/distinctions/catalogues/{$catalogueId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('distinction_catalogues', ['id' => $catalogueId]);
    }

    #[Test]
    public function admin_can_create_update_and_delete_a_distinction(): void
    {
        $admin = User::factory()->webmaster()->create();

        $catalogue = DistinctionCatalogue::create([
            'catalogue_title' => 'Campaign Ribbons ' . uniqid(),
        ]);

        // 1. Create Distinction (verifying legacy distinction_description -> distinction_synopsis mapping)
        $createResponse = $this->actingAs($admin)->postJson('/admin/distinctions', [
            'distinction_title' => 'Medal of Valor',
            'distinction_description' => 'For outstanding bravery in the line of duty.',
            'scope_target' => 'IC',
            'distinction_catalogue_id' => $catalogue->id,
            'distinction_base_colour' => '#1a1a1aFF',
            'mid_layer_mode' => 'css',
            'mid_layer_modifier' => 'distinction-ml-bar',
            'mid_layer_hue' => '#d97706FF',
            'top_layer_mode' => 'css',
            'top_layer_modifier' => 'distinction-tl-star',
            'top_layer_hue' => '#ffffffFF',
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $distinctionId = (int) $createResponse->json('data.id');

        $this->assertDatabaseHas('distinctions', [
            'id' => $distinctionId,
            'distinction_title' => 'Medal of Valor',
            'distinction_synopsis' => 'For outstanding bravery in the line of duty.',
            'scope_target' => 'IC',
            'distinction_catalogue_id' => $catalogue->id,
            'distinction_base_colour' => '#1a1a1aFF',
        ]);

        // 2. Update Distinction
        $this->actingAs($admin)->putJson("/admin/distinctions/{$distinctionId}", [
            'distinction_title' => 'Star of Valor',
            'distinction_synopsis' => 'Highest fleet honour for gallantry.',
            'scope_target' => 'BOTH',
            'distinction_catalogue_id' => '',
            'distinction_base_colour' => '#0f172aFF',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('distinctions', [
            'id' => $distinctionId,
            'distinction_title' => 'Star of Valor',
            'distinction_synopsis' => 'Highest fleet honour for gallantry.',
            'scope_target' => 'BOTH',
            'distinction_catalogue_id' => null,
            'distinction_base_colour' => '#0f172aFF',
        ]);

        // 3. Delete Distinction
        $this->actingAs($admin)->deleteJson("/admin/distinctions/{$distinctionId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('distinctions', ['id' => $distinctionId]);
    }

    #[Test]
    public function distinction_and_catalogue_endpoints_reject_invalid_payloads_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->postJson('/admin/distinctions/catalogues', [
            'catalogue_title' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['catalogue_title']);

        $this->actingAs($admin)->postJson('/admin/distinctions', [
            'distinction_title' => '',
            'scope_target' => 'INVALID',
            'distinction_catalogue_id' => 999999,
            'distinction_base_colour' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'distinction_title',
                'scope_target',
                'distinction_catalogue_id',
                'distinction_base_colour',
            ]);
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_distinctions_or_catalogues(): void
    {
        $member = User::factory()->member()->create();

        $catalogue = DistinctionCatalogue::create([
            'catalogue_title' => 'Protected Catalogue ' . uniqid(),
        ]);

        $distinction = Distinction::create([
            'distinction_title' => 'Protected Award',
            'scope_target' => 'IC',
            'distinction_base_colour' => '#1a1a1aFF',
        ]);

        $this->actingAs($member)->get('/admin/distinctions')->assertForbidden();
        $this->actingAs($member)->getJson('/admin/distinctions/images')->assertForbidden();
        $this->actingAs($member)->postJson('/admin/distinctions', [
            'distinction_title' => 'Unauthorised Distinction',
            'scope_target' => 'IC',
            'distinction_base_colour' => '#000000',
        ])->assertForbidden();
        $this->actingAs($member)->postJson('/admin/distinctions/catalogues', [
            'catalogue_title' => 'Unauthorised Catalogue',
        ])->assertForbidden();
        $this->actingAs($member)->deleteJson("/admin/distinctions/{$distinction->id}")->assertForbidden();
        $this->actingAs($member)->deleteJson("/admin/distinctions/catalogues/{$catalogue->id}")->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/distinctions')->assertRedirect('/login');
        $this->getJson('/admin/distinctions/images')->assertUnauthorized();
        $this->postJson('/admin/distinctions', [
            'distinction_title' => 'Guest Distinction',
        ])->assertUnauthorized();
        $this->postJson('/admin/distinctions/catalogues', [
            'catalogue_title' => 'Guest Catalogue',
        ])->assertUnauthorized();
    }
}