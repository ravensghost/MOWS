<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Book;
use App\Models\BookModule;
use App\Models\Grid;
use App\Models\Module;
use App\Models\User;
use App\Services\PackBridgeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for Lite Book & Grid Layout Polish (Clone Book & Book Blueprints)
 * and Blank Core Grid modules (launch_checklist, site_stats, global_search).
 */
class LiteBookPolishAndCoreModulesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app(PackBridgeService::class)->flush();
    }

    protected function tearDown(): void
    {
        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function webmaster_can_clone_book_deep_copying_attributes_and_modules_without_system_lock(): void
    {
        $admin = User::factory()->webmaster()->create();
        $grid = Grid::firstOrCreate(['grid_title' => 'Full Width']);
        $module = Module::firstOrCreate(['module_token' => 'document'], ['module_title' => 'Document']);

        $source = Book::create([
            'book_title' => 'Portal Home',
            'book_url' => '/portal-home',
            'is_published' => true,
            'grid_id' => $grid->id,
            'pack_slug' => 'story_library',
        ]);
        $source->setAttrs(['container_width' => 'w-full', 'nav_orientation' => 'dock']);

        $pivot = BookModule::create([
            'book_id' => $source->id,
            'module_id' => $module->id,
            'module_sort_order' => 1,
            'is_visible' => true,
        ]);
        $pivot->setAttrs(['title' => 'Welcome Block', 'access_clearance' => 'public']);

        $response = $this->actingAs($admin)
            ->postJson("/admin/books/{$source->id}/clone")
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $clonedId = (int) $response->json('data.id');
        $cloned = Book::with(['attributes', 'bookModules.attributes'])->findOrFail($clonedId);

        $this->assertSame('/portal-home-copy', $cloned->book_url);
        $this->assertFalse((bool) $cloned->is_published);
        $this->assertNull($cloned->pack_slug);
        $this->assertSame('dock', $cloned->getAttr('nav_orientation'));
        $this->assertCount(1, $cloned->bookModules);
        $this->assertSame('Welcome Block', $cloned->bookModules->first()->getAttr('title'));
    }

    #[Test]
    public function webmaster_can_create_book_from_one_click_blueprint(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)
            ->postJson('/admin/books/blueprint', [
                'blueprint' => 'side_dock_workspace',
                'book_title' => 'Writers Workspace',
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $book = Book::with('attributes')->findOrFail((int) $response->json('data.id'));

        $this->assertSame('/writers-workspace', $book->book_url);
        $this->assertSame('dock', $book->getAttr('nav_orientation'));
        $this->assertSame('bottom_bar', $book->getAttr('mobile_nav_mode'));
    }

    #[Test]
    public function core_grid_modules_render_cleanly_including_launch_checklist_provider(): void
    {
        app(PackBridgeService::class)->registerProvider('LaunchChecklistProvider', new class
        {
            public function checklistItems(): array
            {
                return [
                    ['title' => 'Create Starter Divisions', 'url' => '/admin/divisions', 'completed' => false],
                ];
            }
        }, 'rpg_simming');

        $checklistHtml = view('modules.core.launch_checklist', ['moduleSettings' => []])->render();
        $this->assertStringContainsString('Site Launch Checklist', $checklistHtml);
        $this->assertStringContainsString('Create Starter Divisions', $checklistHtml);

        $statsHtml = view('modules.core.site_stats', ['moduleSettings' => []])->render();
        $this->assertStringContainsString('Community Pulse', $statsHtml);

        $searchHtml = view('modules.core.global_search', ['moduleSettings' => []])->render();
        $this->assertStringContainsString('core-global-search-input', $searchHtml);
    }
}
