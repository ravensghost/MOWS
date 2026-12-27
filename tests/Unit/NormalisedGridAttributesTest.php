<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Book;
use App\Models\BookModule;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\Module;
use App\Models\User;
use App\Services\ModuleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests verifying Stage 2 normalised key-value tables
 * (`book_attributes`, `book_module_attributes`, `module_attributes`),
 * the `BookModule` Pivot model, dropped legacy JSON columns, and
 * zero-JSON-decode settings merging + two-part clearance in ModuleService.
 */
class NormalisedGridAttributesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function normalised_attribute_tables_exist_and_legacy_json_columns_are_dropped(): void
    {
        $this->assertTrue(Schema::hasTable('book_attributes'));
        $this->assertTrue(Schema::hasTable('book_module_attributes'));
        $this->assertTrue(Schema::hasTable('module_attributes'));

        $this->assertFalse(Schema::hasColumn('modules', 'module_default_settings'));
        $this->assertFalse(Schema::hasColumn('book_modules', 'book_config'));
        $this->assertFalse(Schema::hasColumn('book_modules', 'access_clearance'));
    }

    #[Test]
    public function book_attributes_and_module_attributes_persist_and_sync_cleanly(): void
    {
        $book = Book::create([
            'book_title' => 'Normalised Layout Book',
            'book_url' => '/normalised-layout-'.uniqid(),
            'is_published' => true,
        ]);

        $book->setAttrs([
            'container_width' => 'max-w-container',
            'nav_orientation' => 'dock',
            'dock_edge' => 'left',
            'mobile_nav_mode' => 'bottom_bar',
        ]);

        $this->assertDatabaseHas('book_attributes', [
            'book_id' => $book->id,
            'attribute_key' => 'nav_orientation',
            'attribute_value' => 'dock',
        ]);

        $freshBook = Book::with('attributes')->findOrFail($book->id);
        $this->assertSame('dock', $freshBook->getAttr('nav_orientation'));
        $this->assertSame('bottom_bar', $freshBook->getAttr('mobile_nav_mode'));

        $module = Module::create([
            'module_title' => 'KV Test Module',
            'module_token' => 'kv_test_module_'.uniqid(),
            'module_default_settings' => [
                'title' => 'Default Heading',
                'limit' => '5',
            ],
        ]);

        $this->assertDatabaseHas('module_attributes', [
            'module_id' => $module->id,
            'attribute_key' => 'title',
            'attribute_value' => 'Default Heading',
        ]);

        $freshModule = Module::with('attributes')->findOrFail($module->id);
        $this->assertSame('Default Heading', $freshModule->getAttr('title'));
        $this->assertSame('5', $freshModule->module_default_settings['limit']);
    }

    #[Test]
    public function book_module_pivot_merges_settings_and_enforces_two_part_clearance(): void
    {
        $grid = Grid::create(['grid_title' => 'Stage 2 Grid '.uniqid()]);
        $cell = GridModule::create([
            'grid_id' => $grid->id,
            'grid_module_title' => 'content',
            'column_span' => 12,
            'row_span' => 1,
            'grid_module_sort_order' => 0,
        ]);

        $book = Book::create([
            'book_title' => 'Pivot Test Book',
            'book_url' => '/pivot-test-'.uniqid(),
            'is_published' => true,
            'grid_id' => $grid->id,
        ]);

        $documentModule = Module::firstOrCreate(
            ['module_token' => 'document'],
            ['module_title' => 'Rich Text Document']
        );
        $documentModule->setAttrs([
            'title' => 'Template Default Title',
            'content' => '<p>Template Default Body</p>',
        ]);

        $pivot = BookModule::create([
            'book_id' => $book->id,
            'module_id' => $documentModule->id,
            'grid_module_id' => $cell->id,
            'module_sort_order' => 0,
            'is_visible' => true,
        ]);

        $pivot->setAttrs([
            'title' => 'Book Specific Title',
            'access_clearance' => 'auth',
            'required_permission' => 'manage_books',
        ]);

        $loadedBook = Book::publishedWithLayout()->findOrFail($book->id);
        $attachedModule = $loadedBook->modules->first();

        $this->assertInstanceOf(BookModule::class, $attachedModule->pivot);
        $this->assertSame('Book Specific Title', $attachedModule->pivot->book_config['title']);
        $this->assertArrayNotHasKey('access_clearance', $attachedModule->pivot->book_config);

        $moduleService = app(ModuleService::class);

        // Guest blocked from auth + manage_books module
        $this->assertNull($moduleService->resolveForRender($attachedModule));

        // Standard member without manage_books blocked
        $member = User::factory()->member()->create();
        $this->actingAs($member);
        $this->assertNull($moduleService->resolveForRender($attachedModule));

        // Webmaster with manage_books allowed, receiving merged default + per-book settings
        $webmaster = User::factory()->webmaster()->create();
        $this->actingAs($webmaster);
        $resolved = $moduleService->resolveForRender($attachedModule);

        $this->assertNotNull($resolved);
        $this->assertSame('modules.core.document', $resolved['view']);
        $this->assertSame('Book Specific Title', $resolved['settings']['title']);
        $this->assertSame('<p>Template Default Body</p>', $resolved['settings']['content']);
    }
}
