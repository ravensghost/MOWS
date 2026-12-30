<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Book;
use App\Models\BookModule;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests verifying Stage 5 Book & Grid Builder UI and persistence:
 * per-page layout flags (`container_width`, `nav_orientation`, `dock_edge`,
 * `mobile_nav_mode`, `drawer_button_pos`, `drawer_open_edge`), two-part Book &
 * Module Access Clearance, 422 validation guards, and Builder view rendering.
 */
class BookBuilderStage5Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_create_and_update_book_with_layout_flags_and_two_part_clearance(): void
    {
        $admin = User::factory()->webmaster()->create();
        $grid = Grid::whereHas('gridModules')->firstOrFail();
        $slug = 'stage5-dock-book-'.uniqid();

        $createResponse = $this->actingAs($admin)->postJson('/admin/books', [
            'book_title' => 'Stage 5 Dock Book',
            'book_url' => $slug,
            'grid_id' => $grid->id,
            'is_published' => true,
            'container_width' => 'w-full',
            'nav_orientation' => 'dock',
            'dock_edge' => 'right',
            'mobile_nav_mode' => 'bottom_bar',
            'drawer_button_pos' => 'start',
            'drawer_open_edge' => 'left',
            'access_clearance' => 'auth',
            'required_permission' => 'manage_books',
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $bookId = (int) $createResponse->json('data.id');
        $book = Book::with('attributes')->findOrFail($bookId);

        $flags = $book->resolveLayoutFlags(strict: true);
        $this->assertSame('w-full', $flags['container_width']);
        $this->assertSame('dock', $flags['nav_orientation']);
        $this->assertSame('right', $flags['dock_edge']);
        $this->assertSame('bottom_bar', $flags['mobile_nav_mode']);
        $this->assertSame('start', $flags['drawer_button_pos']);
        $this->assertSame('left', $flags['drawer_open_edge']);
        $this->assertSame('auth', $book->accessClearance());
        $this->assertSame('manage_books', $book->requiredPermission());

        // Switching to guest clears required_permission cleanly
        $this->actingAs($admin)->putJson("/admin/books/{$book->id}", [
            'book_title' => 'Stage 5 Guest Book',
            'book_url' => '/'.$slug,
            'grid_id' => $grid->id,
            'is_published' => true,
            'nav_orientation' => 'vertical',
            'access_clearance' => 'guest',
            'required_permission' => '',
        ])->assertOk();

        $updated = $book->fresh()->load('attributes');
        $this->assertSame('vertical', $updated->resolveLayoutFlags(strict: true)['nav_orientation']);
        $this->assertSame('guest', $updated->accessClearance());
        $this->assertNull($updated->requiredPermission());
    }

    #[Test]
    public function invalid_layout_flags_and_clearance_are_rejected_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->postJson('/admin/books', [
            'book_title' => 'Bad Flags Book',
            'book_url' => 'bad-flags-'.uniqid(),
            'nav_orientation' => 'diagonal',
            'access_clearance' => 'vip_only',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['nav_orientation', 'access_clearance']);
    }

    #[Test]
    public function book_builder_persists_two_part_module_access_clearance_and_renders_builder_views(): void
    {
        $admin = User::factory()->webmaster()->create();
        $grid = Grid::whereHas('gridModules')->firstOrFail();
        $cell = GridModule::where('grid_id', $grid->id)->firstOrFail();
        $module = Module::firstOrCreate(
            ['module_token' => 'document'],
            ['module_title' => 'Rich Text Document']
        );

        $book = Book::create([
            'book_title' => 'Builder UI Target',
            'book_url' => '/builder-ui-'.uniqid(),
            'is_published' => true,
            'grid_id' => $grid->id,
        ]);
        $book->setAttrs(Book::defaultLayoutAttributesForUrl($book->book_url));

        $this->actingAs($admin)->putJson("/admin/books/{$book->id}", [
            'book_title' => 'Builder UI Target',
            'book_url' => $book->book_url,
            'grid_id' => $grid->id,
            'is_published' => true,
            'modules' => [
                $module->id => [
                    'selected' => '1',
                    'grid_module_id' => $cell->id,
                    'module_sort_order' => 1,
                    'is_visible' => '1',
                    'access_clearance' => 'auth',
                    'required_permission' => 'manage_books',
                    'book_config' => ['title' => 'Staff Notes'],
                ],
            ],
        ])->assertOk();

        $pivot = BookModule::where('book_id', $book->id)
            ->where('module_id', $module->id)
            ->firstOrFail();

        $this->assertSame('auth', $pivot->access_clearance);
        $this->assertSame('manage_books', $pivot->required_permission);

        // Verify both admin Books Manager and visual Book Builder views render cleanly
        $this->actingAs($admin)->get('/admin/books')
            ->assertOk()
            ->assertSee('7-Slot Shell Preset')
            ->assertSee('name="nav_orientation"', false)
            ->assertSee('name="access_clearance"', false);

        $this->actingAs($admin)->get("/admin/books/{$book->id}/edit")
            ->assertOk()
            ->assertSee('name="container_width"', false)
            ->assertSee('name="mobile_nav_mode"', false)
            ->assertSee('name="required_permission"', false);
    }
}
