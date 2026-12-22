<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Grid;
use App\Models\Module;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Feature tests verifying lightweight `updated_at` optimistic concurrency
 * guards across Core Admin Builders (Books, Grids, Table of Contents,
 * Table of Contents Parameters, and Thematic Bindings).
 */
class AdminBuilderConcurrencyTest extends TestCase
{
    use DatabaseTransactions;

    protected User $webmaster;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $role = Role::firstOrCreate([
            'name'       => 'webmaster',
            'guard_name' => 'web',
        ]);

        $this->webmaster = User::factory()->create();
        $this->webmaster->assignRole($role);
    }

    #[Test]
    public function book_update_rejects_stale_timestamp_and_accepts_current_timestamp(): void
    {
        $book = Book::create([
            'book_title'   => 'Concurrency Test Book',
            'book_url'     => '/concurrency-test-book-' . uniqid(),
            'is_published' => true,
        ]);

        $staleTimestamp = $book->updated_at->copy()->subMinutes(5)->toIso8601String();
        $currentTimestamp = $book->updated_at->toIso8601String();

        $this->actingAs($this->webmaster)
            ->putJson(route('admin.books.update', $book), [
                'book_title'          => 'Stale Overwrite Attempt',
                'book_url'            => $book->book_url,
                'is_published'        => true,
                'expected_updated_at' => $staleTimestamp,
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->assertSame('Concurrency Test Book', $book->fresh()->book_title);

        $this->actingAs($this->webmaster)
            ->putJson(route('admin.books.update', $book), [
                'book_title'          => 'Updated Book Title',
                'book_url'            => $book->book_url,
                'is_published'        => true,
                'expected_updated_at' => $currentTimestamp,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('Updated Book Title', $book->fresh()->book_title);
    }

    #[Test]
    public function book_module_config_update_enforces_optimistic_concurrency(): void
    {
        $book = Book::create([
            'book_title'   => 'Module Config Book',
            'book_url'     => '/module-config-book-' . uniqid(),
            'is_published' => true,
        ]);

        $module = Module::create([
            'module_title' => 'Concurrency Test Module',
            'module_token' => 'concurrency_test_module_' . uniqid(),
        ]);

        $staleTimestamp = $book->updated_at->copy()->subMinutes(10)->toIso8601String();
        $currentTimestamp = $book->updated_at->toIso8601String();

        $this->actingAs($this->webmaster)
            ->putJson("/admin/books/{$book->id}/modules/{$module->id}/config", [
                'book_config'         => ['title' => 'Stale Title'],
                'expected_updated_at' => $staleTimestamp,
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->actingAs($this->webmaster)
            ->putJson("/admin/books/{$book->id}/modules/{$module->id}/config", [
                'book_config'         => ['title' => 'Fresh Title'],
                'expected_updated_at' => $currentTimestamp,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['module_id', 'book_config', 'updated_at'],
                'redirect',
            ]);
    }

    #[Test]
    public function grid_update_rejects_stale_timestamp_and_accepts_current_timestamp(): void
    {
        $grid = Grid::create([
            'grid_title'    => 'Concurrency Test Grid',
            'grid_synopsis' => 'Initial synopsis',
        ]);

        $staleTimestamp = $grid->updated_at->copy()->subMinutes(5)->toIso8601String();
        $currentTimestamp = $grid->updated_at->toIso8601String();

        $this->actingAs($this->webmaster)
            ->putJson("/admin/grids/{$grid->id}", [
                'grid_title'          => 'Stale Grid Title',
                'grid_synopsis'       => 'Stale',
                'grid_modules'        => [
                    ['grid_module_title' => 'content', 'column_span' => 12, 'row_span' => 1],
                ],
                'expected_updated_at' => $staleTimestamp,
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->assertSame('Concurrency Test Grid', $grid->fresh()->grid_title);

        $this->actingAs($this->webmaster)
            ->putJson("/admin/grids/{$grid->id}", [
                'grid_title'          => 'Fresh Grid Title',
                'grid_synopsis'       => 'Updated synopsis',
                'grid_modules'        => [
                    ['grid_module_title' => 'content', 'column_span' => 12, 'row_span' => 1],
                ],
                'expected_updated_at' => $currentTimestamp,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('Fresh Grid Title', $grid->fresh()->grid_title);
    }

    #[Test]
    public function table_of_contents_entry_and_parameter_updates_enforce_optimistic_concurrency(): void
    {
        $locationParam = TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'display_location', 'parameter_value' => 'primary'],
            ['parameter_label' => 'label_TableOfContents_Primary', 'parameter_sort_order' => 10]
        );

        TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'access_clearance', 'parameter_value' => 'public'],
            ['parameter_label' => 'label_common_Public', 'parameter_sort_order' => 10]
        );

        $customParam = TableOfContentParameter::create([
            'parameter_mode'       => 'group',
            'parameter_value'      => 'Concurrency Group ' . uniqid(),
            'parameter_label'      => 'label_concurrency_group',
            'parameter_sort_order' => 90,
        ]);

        $entry = TableOfContent::create([
            'translation_code_key' => 'nav_concurrency_' . uniqid(),
            'destination_url'      => '/concurrency-nav-' . uniqid(),
            'display_location'     => $locationParam->parameter_value,
            'access_clearance'     => 'public',
            'window_target'        => '_self',
            'entry_sort_order'     => 10,
            'group_sort_order'     => 0,
            'is_visible'           => true,
        ]);

        // 1. Entry concurrency check
        $this->actingAs($this->webmaster)
            ->putJson("/admin/table-of-contents/{$entry->id}", [
                'translation_code_key' => $entry->translation_code_key,
                'destination_url'      => '/stale-url',
                'display_location'     => 'primary',
                'access_clearance'     => 'public',
                'window_target'        => '_self',
                'entry_sort_order'     => 10,
                'is_visible'           => true,
                'expected_updated_at'  => $entry->updated_at->copy()->subMinutes(5)->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->actingAs($this->webmaster)
            ->putJson("/admin/table-of-contents/{$entry->id}", [
                'translation_code_key' => $entry->translation_code_key,
                'destination_url'      => '/updated-concurrency-url',
                'display_location'     => 'primary',
                'access_clearance'     => 'public',
                'window_target'        => '_self',
                'entry_sort_order'     => 20,
                'is_visible'           => true,
                'expected_updated_at'  => $entry->updated_at->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('/updated-concurrency-url', $entry->fresh()->destination_url);

        // 2. Parameter concurrency check
        $this->actingAs($this->webmaster)
            ->putJson("/admin/table-of-contents/options/{$customParam->id}", [
                'parameter_mode'       => 'group',
                'parameter_value'      => 'Stale Value',
                'parameter_label'      => 'label_stale',
                'parameter_sort_order' => 95,
                'expected_updated_at'  => $customParam->updated_at->copy()->subMinutes(5)->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->actingAs($this->webmaster)
            ->putJson("/admin/table-of-contents/options/{$customParam->id}", [
                'parameter_mode'       => 'group',
                'parameter_value'      => 'Fresh Group Value',
                'parameter_label'      => 'label_fresh',
                'parameter_sort_order' => 95,
                'expected_updated_at'  => $customParam->updated_at->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('Fresh Group Value', $customParam->fresh()->parameter_value);
    }

    #[Test]
    public function thematic_binding_css_update_enforces_optimistic_concurrency(): void
    {
        $tempDirName = 'test_concurrency_skin_' . uniqid();
        $tempSkinPath = public_path('skins/' . $tempDirName);

        try {
            ThematicBinding::query()->update(['is_global_default' => 0]);

            $skin = ThematicBinding::create([
                'binding_title'         => 'Temp Concurrency Skin',
                'directory_name'        => $tempDirName,
                'package_version'       => '1.0',
                'is_active'             => 1,
                'is_global_default'     => 1,
                'custom_head_injection' => '',
            ]);

            $staleTimestamp = $skin->updated_at->copy()->subMinutes(5)->toIso8601String();
            $currentTimestamp = $skin->updated_at->toIso8601String();

            $this->actingAs($this->webmaster)
                ->postJson(route('admin.thematic_bindings.css'), [
                    'custom_head_injection' => '<!-- stale -->',
                    'theme_vars'            => [],
                    'expected_updated_at'   => $staleTimestamp,
                ])
                ->assertStatus(409)
                ->assertJsonPath('status', 'error')
                ->assertJsonPath('data.conflict', true);

            $this->actingAs($this->webmaster)
                ->postJson(route('admin.thematic_bindings.css'), [
                    'custom_head_injection' => '<!-- fresh -->',
                    'theme_vars'            => [],
                    'expected_updated_at'   => $currentTimestamp,
                ])
                ->assertOk()
                ->assertJsonPath('status', 'success');

            $this->assertSame('<!-- fresh -->', $skin->fresh()->custom_head_injection);
        } finally {
            if (is_dir($tempSkinPath)) {
                File::deleteDirectory($tempSkinPath);
            }
        }
    }
}