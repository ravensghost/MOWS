<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Division;
use App\Models\Insignia;
use App\Models\InsigniaCatalogue;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hub-anchored Feature tests for Admin\InsigniaController and Admin\InsigniaCatalogueController
 * <-> resources/views/admin/insignia.blade.php,
 * covering hub rendering, Insignia & Catalogue CRUD, division assignment, reordering, image listing,
 * JSON manifest export/template/import, cache invalidation, and 401/403/422 clearance boundaries.
 */
class InsigniaControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_view_the_insignia_manager_hub(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/insignia')
            ->assertOk();
    }

    #[Test]
    public function admin_can_create_update_assign_divisions_and_delete_an_insignia_catalogue(): void
    {
        $admin = User::factory()->webmaster()->create();

        $divisionA = Division::create([
            'division_title' => 'Command ' . uniqid(),
            'division_base_colour' => '#dc2626FF',
            'division_sort_order' => 1,
            'is_visible' => true,
        ]);

        $divisionB = Division::create([
            'division_title' => 'Operations ' . uniqid(),
            'division_base_colour' => '#eab308FF',
            'division_sort_order' => 2,
            'is_visible' => true,
        ]);

        Cache::forever('module_personae_table_divisions', ['stale' => true]);

        // 1. Create Insignia Catalogue
        $createResponse = $this->actingAs($admin)->postJson('/admin/insignia/catalogues', [
            'catalogue_title' => 'Starfleet Command Insignia ' . uniqid(),
            'is_visible' => true,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $catalogueId = (int) $createResponse->json('data.id');

        $this->assertFalse(Cache::has('module_personae_table_divisions'));
        $this->assertDatabaseHas('insignia_catalogues', [
            'id' => $catalogueId,
            'is_visible' => 1,
        ]);

        // 2. Update Insignia Catalogue
        $this->actingAs($admin)->putJson("/admin/insignia/catalogues/{$catalogueId}", [
            'catalogue_title' => 'Starfleet Fleet Insignia',
            'is_visible' => false,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('insignia_catalogues', [
            'id' => $catalogueId,
            'catalogue_title' => 'Starfleet Fleet Insignia',
            'is_visible' => 0,
        ]);

        // 3. Assign divisions to catalogue and verify unassigning clears previous link
        $this->actingAs($admin)->postJson("/admin/insignia/catalogues/{$catalogueId}/assign", [
            'divisions' => [$divisionA->id, $divisionB->id],
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame($catalogueId, $divisionA->fresh()->insignia_catalogue_id);
        $this->assertSame($catalogueId, $divisionB->fresh()->insignia_catalogue_id);

        $this->actingAs($admin)->postJson("/admin/insignia/catalogues/{$catalogueId}/assign", [
            'divisions' => [$divisionA->id],
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame($catalogueId, $divisionA->fresh()->insignia_catalogue_id);
        $this->assertNull($divisionB->fresh()->insignia_catalogue_id);

        // 4. Delete Insignia Catalogue
        $this->actingAs($admin)->deleteJson("/admin/insignia/catalogues/{$catalogueId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('insignia_catalogues', ['id' => $catalogueId]);
    }

    #[Test]
    public function admin_can_create_update_reorder_list_images_and_delete_insignia(): void
    {
        $admin = User::factory()->webmaster()->create();

        $catalogue = InsigniaCatalogue::create([
            'catalogue_title' => 'Officer Ranks ' . uniqid(),
            'is_visible' => true,
        ]);

        Cache::forever('module_personae_table_divisions', ['stale' => true]);

        // 1. Create Insignia
        $createResponse = $this->actingAs($admin)->postJson('/admin/insignia', [
            'insignia_catalogue_id' => $catalogue->id,
            'insignia_title' => 'Lieutenant',
            'abbreviated_title' => 'LT',
            'insignia_description' => 'Junior bridge officer.',
            'mid_layer_mode' => 'css',
            'mid_layer_modifier' => 'insignia-mid-original',
            'mid_layer_hue' => '#1a1a1aFF',
            'top_layer_mode' => 'css',
            'top_layer_modifier' => 'insignia-top-pip',
            'top_layer_hue' => '#ffffffFF',
            'insignia_sort_order' => 10,
            'is_visible' => true,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $insigniaId = (int) $createResponse->json('data.id');

        $this->assertFalse(Cache::has('module_personae_table_divisions'));
        $this->assertDatabaseHas('insignia', [
            'id' => $insigniaId,
            'insignia_catalogue_id' => $catalogue->id,
            'insignia_title' => 'Lieutenant',
            'abbreviated_title' => 'LT',
            'insignia_synopsis' => 'Junior bridge officer.',
            'is_visible' => 1,
        ]);

        // 2. Update Insignia
        $this->actingAs($admin)->putJson("/admin/insignia/{$insigniaId}", [
            'insignia_catalogue_id' => $catalogue->id,
            'insignia_title' => 'Lieutenant Commander',
            'abbreviated_title' => 'LCDR',
            'insignia_synopsis' => 'Senior department head.',
            'mid_layer_mode' => 'css',
            'top_layer_mode' => 'image',
            'top_layer_asset' => 'sgp.png',
            'insignia_sort_order' => 20,
            'is_visible' => true,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('insignia', [
            'id' => $insigniaId,
            'insignia_title' => 'Lieutenant Commander',
            'abbreviated_title' => 'LCDR',
            'insignia_synopsis' => 'Senior department head.',
            'top_layer_mode' => 'image',
            'top_layer_asset' => 'sgp.png',
        ]);

        // 3. Reorder Insignia
        $secondInsignia = Insignia::create([
            'insignia_catalogue_id' => $catalogue->id,
            'insignia_title' => 'Commander',
            'abbreviated_title' => 'CMDR',
            'mid_layer_mode' => 'css',
            'top_layer_mode' => 'css',
            'insignia_sort_order' => 30,
            'is_visible' => true,
        ]);

        $this->actingAs($admin)->postJson('/admin/insignia/reorder', [
            'items' => [
                ['id' => $insigniaId, 'insignia_sort_order' => 40],
                ['id' => $secondInsignia->id, 'insignia_sort_order' => 5],
            ],
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(40, (int) Insignia::findOrFail($insigniaId)->insignia_sort_order);
        $this->assertSame(5, (int) $secondInsignia->fresh()->insignia_sort_order);

        // 4. List images endpoint returns clean array payload
        $this->actingAs($admin)
            ->getJson('/admin/insignia/images?catalogue_title=nonexistent_set')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data', []);

        // 5. Delete Insignia
        $this->actingAs($admin)->deleteJson("/admin/insignia/{$insigniaId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('insignia', ['id' => $insigniaId]);
    }

    #[Test]
    public function admin_can_export_download_template_and_merge_import_insignia_manifest(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/insignia/export')
            ->assertOk()
            ->assertHeader('content-type', 'application/json');

        $this->actingAs($admin)
            ->get('/admin/insignia/template')
            ->assertOk()
            ->assertHeader('content-type', 'application/json');

        $uniqueCatalogueTitle = 'Imported Ranks ' . uniqid();
        $manifestJson = json_encode([
            'meta' => [
                'engine' => 'MOWS Engine',
                'type' => 'insignia_manifest',
                'version' => '1.0',
            ],
            'insignia_catalogues' => [
                [
                    'catalogue_title' => $uniqueCatalogueTitle,
                    'is_visible' => true,
                    'insignia' => [
                        [
                            'insignia_title' => 'Fleet Captain',
                            'abbreviated_title' => 'FCAPT',
                            'insignia_synopsis' => 'Senior squadron commander.',
                            'insignia_sort_order' => 60,
                            'is_visible' => true,
                            'mid_layer_mode' => 'css',
                            'mid_layer_modifier' => 'insignia-mid-original',
                            'mid_layer_hue' => '#1a1a1aFF',
                            'top_layer_mode' => 'css',
                            'top_layer_modifier' => 'insignia-top-pip',
                            'top_layer_hue' => '#ffffffFF',
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $file = UploadedFile::fake()->createWithContent('insignia_manifest.json', $manifestJson);

        $this->actingAs($admin)->postJson('/admin/insignia/import', [
            'file' => $file,
            'mode' => 'merge',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $importedCatalogue = InsigniaCatalogue::where('catalogue_title', $uniqueCatalogueTitle)->firstOrFail();

        $this->assertDatabaseHas('insignia', [
            'insignia_catalogue_id' => $importedCatalogue->id,
            'insignia_title' => 'Fleet Captain',
            'abbreviated_title' => 'FCAPT',
        ]);
    }

    #[Test]
    public function insignia_and_catalogue_endpoints_reject_invalid_payloads_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->postJson('/admin/insignia/catalogues', [
            'catalogue_title' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['catalogue_title']);

        $this->actingAs($admin)->postJson('/admin/insignia', [
            'insignia_catalogue_id' => 999999,
            'insignia_title' => '',
            'abbreviated_title' => '',
            'mid_layer_mode' => 'invalid',
            'top_layer_mode' => 'invalid',
        ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'insignia_catalogue_id',
                'insignia_title',
                'abbreviated_title',
                'mid_layer_mode',
                'top_layer_mode',
            ]);

        $this->actingAs($admin)->postJson('/admin/insignia/reorder', [
            'items' => [],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        $invalidFile = UploadedFile::fake()->createWithContent('bad_insignia.json', '{"invalid": true}');

        $this->actingAs($admin)->postJson('/admin/insignia/import', [
            'file' => $invalidFile,
            'mode' => 'merge',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_insignia_or_catalogues(): void
    {
        $member = User::factory()->member()->create();

        $catalogue = InsigniaCatalogue::create([
            'catalogue_title' => 'Protected Ranks ' . uniqid(),
            'is_visible' => true,
        ]);

        $insignia = Insignia::create([
            'insignia_catalogue_id' => $catalogue->id,
            'insignia_title' => 'Ensign',
            'abbreviated_title' => 'ENS',
            'mid_layer_mode' => 'css',
            'top_layer_mode' => 'css',
            'insignia_sort_order' => 1,
            'is_visible' => true,
        ]);

        $this->actingAs($member)->get('/admin/insignia')->assertForbidden();
        $this->actingAs($member)->postJson('/admin/insignia/catalogues', [
            'catalogue_title' => 'Unauthorised Catalogue',
        ])->assertForbidden();
        $this->actingAs($member)->postJson('/admin/insignia', [
            'insignia_catalogue_id' => $catalogue->id,
            'insignia_title' => 'Unauthorised Rank',
            'abbreviated_title' => 'UNAUTH',
            'mid_layer_mode' => 'css',
            'top_layer_mode' => 'css',
        ])->assertForbidden();
        $this->actingAs($member)->postJson('/admin/insignia/reorder', [
            'items' => [['id' => $insignia->id, 'insignia_sort_order' => 99]],
        ])->assertForbidden();
        $this->actingAs($member)->getJson('/admin/insignia/images')->assertForbidden();
        $this->actingAs($member)->get('/admin/insignia/export')->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/insignia')->assertRedirect('/login');
        $this->postJson('/admin/insignia/catalogues', [
            'catalogue_title' => 'Guest Catalogue',
        ])->assertUnauthorized();
        $this->postJson('/admin/insignia', [
            'insignia_title' => 'Guest Rank',
        ])->assertUnauthorized();
        $this->postJson('/admin/insignia/reorder', [
            'items' => [],
        ])->assertUnauthorized();
        $this->getJson('/admin/insignia/images')->assertUnauthorized();
        $this->get('/admin/insignia/export')->assertRedirect('/login');
    }
}