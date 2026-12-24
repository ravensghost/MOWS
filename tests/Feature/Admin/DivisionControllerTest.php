<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Assignment;
use App\Models\Division;
use App\Models\DivisionCatalogue;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hub-anchored Feature tests for Admin\DivisionController, Admin\DivisionCatalogueController,
 * and Admin\AssignmentController <-> resources/views/admin/divisions.blade.php,
 * covering Division/Assignment/Catalogue CRUD, catalogue assignment, JSON manifest export/template/import,
 * cache invalidation, and 401/403/422 clearance boundaries.
 */
class DivisionControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_view_divisions_hub_and_manage_divisions_and_assignments(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/divisions')
            ->assertOk();

        Cache::forever('global_division_colours', ['stale' => true]);

        // 1. Create Division
        $divisionResponse = $this->actingAs($admin)->postJson('/admin/divisions', [
            'division_title' => 'Engineering ' . uniqid(),
            'division_description' => 'Maintains station technical systems and warp drives.',
            'division_base_colour' => '#10b981',
            'division_sort_order' => 2,
            'is_visible' => true,
        ]);

        $divisionResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $divisionId = (int) $divisionResponse->json('data.id');
        $division = Division::findOrFail($divisionId);

        $this->assertFalse(Cache::has('global_division_colours'));
        $this->assertDatabaseHas('divisions', [
            'id' => $divisionId,
            'division_base_colour' => '#10b981',
            'is_visible' => 1,
        ]);

        // 2. Update Division
        $this->actingAs($admin)->putJson("/admin/divisions/{$divisionId}", [
            'division_title' => 'Starfleet Engineering',
            'division_synopsis' => 'Updated engineering mandate.',
            'division_base_colour' => '#059669FF',
            'division_sort_order' => 3,
            'is_visible' => true,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('divisions', [
            'id' => $divisionId,
            'division_title' => 'Starfleet Engineering',
            'division_base_colour' => '#059669FF',
            'division_sort_order' => 3,
        ]);

        // 3. Create, Update, and Delete Assignment under the Division
        $assignmentResponse = $this->actingAs($admin)->postJson("/admin/assignments/divisions/{$divisionId}", [
            'assignment_title' => 'Chief Engineer',
            'assignment_synopsis' => 'Leads the engineering department.',
            'maximum_occupants' => 1,
            'is_recruitment_open' => true,
            'is_visible' => true,
        ]);

        $assignmentResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $assignmentId = (int) $assignmentResponse->json('data.id');

        $this->assertDatabaseHas('assignments', [
            'id' => $assignmentId,
            'division_id' => $divisionId,
            'assignment_title' => 'Chief Engineer',
            'maximum_occupants' => 1,
            'is_recruitment_open' => 1,
        ]);

        $this->actingAs($admin)->putJson("/admin/assignments/{$assignmentId}", [
            'division_id' => $divisionId,
            'assignment_title' => 'Deputy Chief Engineer',
            'assignment_synopsis' => 'Assists the Chief Engineer.',
            'maximum_occupants' => 2,
            'is_recruitment_open' => false,
            'is_visible' => true,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('assignments', [
            'id' => $assignmentId,
            'assignment_title' => 'Deputy Chief Engineer',
            'maximum_occupants' => 2,
            'is_recruitment_open' => 0,
        ]);

        $this->actingAs($admin)->deleteJson("/admin/assignments/{$assignmentId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('assignments', ['id' => $assignmentId]);

        // 4. Delete Division
        $this->actingAs($admin)->deleteJson("/admin/divisions/{$division->id}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('divisions', ['id' => $division->id]);
    }

    #[Test]
    public function admin_can_manage_division_catalogues_and_assign_divisions(): void
    {
        $admin = User::factory()->webmaster()->create();

        $divisionA = Division::create([
            'division_title' => 'Tactical ' . uniqid(),
            'division_base_colour' => '#ef4444FF',
            'division_sort_order' => 1,
            'is_visible' => true,
        ]);

        $divisionB = Division::create([
            'division_title' => 'Security ' . uniqid(),
            'division_base_colour' => '#f59e0bFF',
            'division_sort_order' => 2,
            'is_visible' => true,
        ]);

        // 1. Create Catalogue
        $createResponse = $this->actingAs($admin)->postJson('/admin/divisions/catalogues', [
            'catalogue_title' => 'Starbase Operations ' . uniqid(),
            'catalogue_synopsis' => 'Core station divisions.',
            'is_visible' => true,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $catalogueId = (int) $createResponse->json('data.id');

        // 2. Update Catalogue
        $this->actingAs($admin)->putJson("/admin/divisions/catalogues/{$catalogueId}", [
            'catalogue_title' => 'Deep Space Operations',
            'catalogue_synopsis' => 'Updated station divisions.',
            'is_visible' => true,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('division_catalogues', [
            'id' => $catalogueId,
            'catalogue_title' => 'Deep Space Operations',
        ]);

        // 3. Assign divisions to catalogue and verify unassigning swaps cleanly
        $this->actingAs($admin)->postJson("/admin/divisions/catalogues/{$catalogueId}/assign", [
            'division_ids' => [$divisionA->id, $divisionB->id],
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame($catalogueId, $divisionA->fresh()->division_catalogue_id);
        $this->assertSame($catalogueId, $divisionB->fresh()->division_catalogue_id);

        $this->actingAs($admin)->postJson("/admin/divisions/catalogues/{$catalogueId}/assign", [
            'division_ids' => [$divisionA->id],
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame($catalogueId, $divisionA->fresh()->division_catalogue_id);
        $this->assertNull($divisionB->fresh()->division_catalogue_id);

        // 4. Delete Catalogue
        $this->actingAs($admin)->deleteJson("/admin/divisions/catalogues/{$catalogueId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('division_catalogues', ['id' => $catalogueId]);
    }

    #[Test]
    public function admin_can_export_download_template_and_merge_import_divisions_manifest(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/divisions/export')
            ->assertOk()
            ->assertHeader('content-type', 'application/json');

        $this->actingAs($admin)
            ->get('/admin/divisions/template')
            ->assertOk()
            ->assertHeader('content-type', 'application/json');

        $uniqueDivisionTitle = 'Imported Science ' . uniqid();
        $manifestJson = json_encode([
            'meta' => [
                'engine' => 'MOWS Engine',
                'type' => 'divisions_assignments_manifest',
                'version' => '2.0',
            ],
            'divisions' => [
                [
                    'division_title' => $uniqueDivisionTitle,
                    'division_synopsis' => 'Imported planetary survey division.',
                    'division_base_colour' => '#3b82f6FF',
                    'division_sort_order' => 10,
                    'is_visible' => true,
                    'assignments' => [
                        [
                            'assignment_title' => 'Lead Xenobiologist',
                            'assignment_synopsis' => 'Catalogues non-terrestrial life.',
                            'assignment_sort_order' => 1,
                            'maximum_occupants' => 2,
                            'is_recruitment_open' => true,
                            'is_visible' => true,
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $file = UploadedFile::fake()->createWithContent('divisions_manifest.json', $manifestJson);

        $this->actingAs($admin)->postJson('/admin/divisions/import', [
            'file' => $file,
            'mode' => 'merge',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $importedDivision = Division::where('division_title', $uniqueDivisionTitle)->firstOrFail();

        $this->assertDatabaseHas('assignments', [
            'division_id' => $importedDivision->id,
            'assignment_title' => 'Lead Xenobiologist',
            'maximum_occupants' => 2,
        ]);
    }

    #[Test]
    public function division_and_assignment_endpoints_reject_invalid_payloads_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $division = Division::create([
            'division_title' => 'Validation Division ' . uniqid(),
            'division_base_colour' => '#374151FF',
            'division_sort_order' => 1,
            'is_visible' => true,
        ]);

        $this->actingAs($admin)->postJson('/admin/divisions', [
            'division_title' => '',
            'division_base_colour' => '#1234567890',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['division_title', 'division_base_colour']);

        $this->actingAs($admin)->postJson("/admin/assignments/divisions/{$division->id}", [
            'assignment_title' => '',
            'maximum_occupants' => 0,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['assignment_title', 'maximum_occupants']);

        $invalidFile = UploadedFile::fake()->createWithContent('bad_manifest.json', '{"invalid": true}');

        $this->actingAs($admin)->postJson('/admin/divisions/import', [
            'file' => $invalidFile,
            'mode' => 'merge',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_divisions_catalogues_or_assignments(): void
    {
        $member = User::factory()->member()->create();

        $division = Division::create([
            'division_title' => 'Protected Division ' . uniqid(),
            'division_base_colour' => '#374151FF',
            'division_sort_order' => 1,
            'is_visible' => true,
        ]);

        $catalogue = DivisionCatalogue::create([
            'catalogue_title' => 'Protected Catalogue ' . uniqid(),
            'is_visible' => true,
        ]);

        $assignment = Assignment::create([
            'division_id' => $division->id,
            'assignment_title' => 'Protected Post',
            'maximum_occupants' => 1,
            'is_recruitment_open' => false,
            'assignment_sort_order' => 1,
            'is_visible' => true,
        ]);

        $this->actingAs($member)->get('/admin/divisions')->assertForbidden();
        $this->actingAs($member)->postJson('/admin/divisions', [
            'division_title' => 'Unauthorised Division',
            'division_base_colour' => '#000000',
        ])->assertForbidden();
        $this->actingAs($member)->postJson('/admin/divisions/catalogues', [
            'catalogue_title' => 'Unauthorised Catalogue',
        ])->assertForbidden();
        $this->actingAs($member)->postJson("/admin/assignments/divisions/{$division->id}", [
            'assignment_title' => 'Unauthorised Post',
        ])->assertForbidden();
        $this->actingAs($member)->deleteJson("/admin/assignments/{$assignment->id}")->assertForbidden();
        $this->actingAs($member)->deleteJson("/admin/divisions/catalogues/{$catalogue->id}")->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/divisions')->assertRedirect('/login');
        $this->postJson('/admin/divisions', [
            'division_title' => 'Guest Division',
        ])->assertUnauthorized();
        $this->postJson('/admin/divisions/catalogues', [
            'catalogue_title' => 'Guest Catalogue',
        ])->assertUnauthorized();
        $this->postJson("/admin/assignments/divisions/{$division->id}", [
            'assignment_title' => 'Guest Post',
        ])->assertUnauthorized();
    }
}