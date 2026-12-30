<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Book;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\GridController <-> resources/views/admin/books_grid_builder.blade.php,
 * covering Grid CRUD & slot synchronisation, optimistic concurrency (409),
 * codeless-first in-use & core slot guardrails, audit logging, and 401/403/422 boundaries.
 */
class GridControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_create_a_grid_with_slots_and_record_audit_log(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/grids', [
            'grid_title' => 'Two-Column Narrative Grid',
            'grid_synopsis' => 'Main content with a right-hand sidebar.',
            'grid_modules' => [
                ['grid_module_title' => 'content', 'column_span' => 8, 'row_span' => 1],
                ['grid_module_title' => 'sidebar', 'column_span' => 4, 'row_span' => 1],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.grid_title', 'Two-Column Narrative Grid');

        $gridId = (int) $response->json('data.id');

        $this->assertDatabaseHas('grids', [
            'id' => $gridId,
            'grid_title' => 'Two-Column Narrative Grid',
        ]);
        $this->assertDatabaseHas('grid_modules', [
            'grid_id' => $gridId,
            'grid_module_title' => 'content',
            'column_span' => 8,
        ]);
        $this->assertDatabaseHas('grid_modules', [
            'grid_id' => $gridId,
            'grid_module_title' => 'sidebar',
            'column_span' => 4,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'grid.created',
            'user_id' => $admin->id,
            'target_id' => $gridId,
        ]);
    }

    #[Test]
    public function grid_update_rejects_stale_timestamp_and_accepts_current_timestamp(): void
    {
        $admin = User::factory()->webmaster()->create();

        $grid = Grid::create([
            'grid_title' => 'Concurrency Test Grid',
            'grid_synopsis' => 'Initial synopsis',
        ]);

        $staleTimestamp = $grid->updated_at->copy()->subMinutes(5)->toIso8601String();
        $currentTimestamp = $grid->updated_at->toIso8601String();

        $this->actingAs($admin)
            ->putJson("/admin/grids/{$grid->id}", [
                'grid_title' => 'Stale Grid Title',
                'grid_synopsis' => 'Stale',
                'grid_modules' => [
                    ['grid_module_title' => 'content', 'column_span' => 12, 'row_span' => 1],
                ],
                'expected_updated_at' => $staleTimestamp,
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->assertSame('Concurrency Test Grid', $grid->fresh()->grid_title);

        $this->actingAs($admin)
            ->putJson("/admin/grids/{$grid->id}", [
                'grid_title' => 'Fresh Grid Title',
                'grid_synopsis' => 'Updated synopsis',
                'grid_modules' => [
                    ['grid_module_title' => 'content', 'column_span' => 12, 'row_span' => 1],
                ],
                'expected_updated_at' => $currentTimestamp,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('Fresh Grid Title', $grid->fresh()->grid_title);
    }

    #[Test]
    public function in_use_grids_cannot_be_deleted_and_core_grid_slots_cannot_be_wiped(): void
    {
        $admin = User::factory()->webmaster()->create();

        $grid = Grid::create([
            'grid_title' => 'Protected Core Test Grid',
            'grid_synopsis' => 'Test grid assigned to a core recovery book.',
        ]);

        $contentSlot = GridModule::create([
            'grid_id' => $grid->id,
            'grid_module_title' => 'Content',
            'column_span' => 12,
            'row_span' => 12,
            'grid_module_sort_order' => 0,
        ]);

        $coreBook = Book::updateOrCreate(
            ['book_url' => '/admin/command-centre'],
            [
                'book_title' => 'Command Centre',
                'is_published' => true,
                'grid_id' => $grid->id,
            ]
        );

        // 1. Deleting an in-use Grid must fail with 422
        $this->actingAs($admin)
            ->deleteJson("/admin/grids/{$grid->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 2. Wiping the required 'Content' slot on a core recovery Grid must fail with 422
        $this->actingAs($admin)
            ->putJson("/admin/grids/{$grid->id}", [
                'grid_title' => 'Protected Core Test Grid',
                'grid_modules' => [
                    [
                        'grid_module_title' => 'CustomOnlySlot',
                        'column_span' => 12,
                        'row_span' => 4,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('grid_modules', ['id' => $contentSlot->id]);

        // 3. Reassigning the book frees the Grid for deletion and records an audit log
        $coreBook->update(['grid_id' => null]);

        $this->actingAs($admin)
            ->deleteJson("/admin/grids/{$grid->id}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'grid.deleted',
            'user_id' => $admin->id,
        ]);
    }

    #[Test]
    public function store_validates_required_title_and_grid_span_bounds(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->postJson('/admin/grids', [
                'grid_title' => '',
                'grid_modules' => [
                    ['grid_module_title' => 'content', 'column_span' => 15, 'row_span' => 0],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors([
                'grid_title',
                'grid_modules.0.column_span',
                'grid_modules.0.row_span',
            ]);
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_grids(): void
    {
        $member = User::factory()->member()->create();
        $grid = Grid::create(['grid_title' => 'Protected Grid']);

        $this->actingAs($member)
            ->postJson('/admin/grids', ['grid_title' => 'Blocked Grid'])
            ->assertForbidden();

        $this->actingAs($member)
            ->putJson("/admin/grids/{$grid->id}", ['grid_title' => 'Blocked Update'])
            ->assertForbidden();

        $this->actingAs($member)
            ->deleteJson("/admin/grids/{$grid->id}")
            ->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson('/admin/grids', ['grid_title' => 'Guest Grid'])
            ->assertUnauthorized();

        $this->putJson("/admin/grids/{$grid->id}", ['grid_title' => 'Guest Update'])
            ->assertUnauthorized();

        $this->deleteJson("/admin/grids/{$grid->id}")
            ->assertUnauthorized();
    }
}
