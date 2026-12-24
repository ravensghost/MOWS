<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Configuration;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\LexiconCodex;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Verifies codeless-first UI guardrails across Books, Grids, Table of Contents,
 * Lexicon Codex languages, self-healing system Book fallbacks, and audit logging.
 */
class CodelessUiHardeningTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function core_recovery_books_cannot_be_deleted_unpublished_or_retargeted(): void
    {
        $admin = User::factory()->webmaster()->create();

        $coreBook = Book::firstOrCreate(
            ['book_url' => '/admin/books'],
            ['book_title' => 'Books & Grids', 'is_published' => true]
        );

        $this->actingAs($admin)
            ->deleteJson("/admin/books/{$coreBook->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('books', ['id' => $coreBook->id]);

        $this->actingAs($admin)
            ->putJson("/admin/books/{$coreBook->id}", [
                'book_title' => 'Books & Grids',
                'book_url' => '/admin/books',
                'is_published' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($admin)
            ->putJson("/admin/books/{$coreBook->id}", [
                'book_title' => 'Books & Grids',
                'book_url' => '/custom-books-moved',
                'is_published' => true,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    #[Test]
    public function custom_books_cannot_collide_with_reserved_route_prefixes(): void
    {
        $admin = User::factory()->webmaster()->create();

        foreach (['/setup', '/setup/custom', '/login', '/api/custom', '/media/secure'] as $reservedUrl) {
            $this->actingAs($admin)
                ->postJson('/admin/books', [
                    'book_title' => 'Reserved Collision Test',
                    'book_url' => $reservedUrl,
                    'is_published' => true,
                ])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error');
        }
    }

    #[Test]
    public function load_system_book_self_heals_when_admin_book_is_missing(): void
    {
        $admin = User::factory()->webmaster()->create();

        Book::where('book_url', '/admin/books')->delete();

        $this->actingAs($admin)
            ->get('/admin/books')
            ->assertOk();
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
    public function table_of_contents_blocks_unsafe_uris_circular_loops_and_core_link_deletion(): void
    {
        $admin = User::factory()->webmaster()->create();

        TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'display_location', 'parameter_value' => 'primary'],
            ['parameter_title' => 'Primary', 'parameter_sort_order' => 1]
        );
        TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'access_clearance', 'parameter_value' => 'public'],
            ['parameter_title' => 'Public', 'parameter_sort_order' => 0]
        );

        // 1. Unsafe URI schemes must be rejected
        foreach (['javascript:alert(1)', 'JaVaScRiPt:void(0)', 'data:text/html,<script>alert(1)</script>'] as $unsafeUri) {
            $this->actingAs($admin)
                ->postJson('/admin/table-of-contents', [
                    'translation_code_key' => 'public_label_UnsafeTest',
                    'destination_url' => $unsafeUri,
                    'display_location' => 'primary',
                    'access_clearance' => 'public',
                    'window_target' => '_self',
                    'entry_sort_order' => 99,
                    'is_visible' => true,
                ])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error');
        }

        // 2. Core recovery links cannot be deleted or hidden
        $coreEntry = TableOfContent::firstOrCreate(
            ['destination_url' => '/admin/command-centre', 'display_location' => 'primary'],
            [
                'translation_code_key' => 'admin_label_CommandCentre',
                'access_clearance' => 'public',
                'window_target' => '_self',
                'entry_sort_order' => 10,
                'group_sort_order' => 0,
                'is_visible' => true,
            ]
        );

        $this->actingAs($admin)
            ->deleteJson("/admin/table-of-contents/{$coreEntry->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/{$coreEntry->id}", [
                'translation_code_key' => 'admin_label_CommandCentre',
                'destination_url' => '/admin/command-centre',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'window_target' => '_self',
                'entry_sort_order' => 10,
                'is_visible' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 3. Circular parent loops (self-parent and A -> B -> A) must be blocked
        $entryA = TableOfContent::create([
            'translation_code_key' => 'public_label_CycleA',
            'destination_url' => '/cycle-a',
            'display_location' => 'primary',
            'access_clearance' => 'public',
            'window_target' => '_self',
            'entry_sort_order' => 50,
            'group_sort_order' => 0,
            'is_visible' => true,
        ]);

        $entryB = TableOfContent::create([
            'parent_entry_id' => $entryA->id,
            'translation_code_key' => 'public_label_CycleB',
            'destination_url' => '/cycle-b',
            'display_location' => 'primary',
            'access_clearance' => 'public',
            'window_target' => '_self',
            'entry_sort_order' => 51,
            'group_sort_order' => 0,
            'is_visible' => true,
        ]);

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/{$entryA->id}", [
                'parent_entry_id' => $entryB->id,
                'translation_code_key' => 'public_label_CycleA',
                'destination_url' => '/cycle-a',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'window_target' => '_self',
                'entry_sort_order' => 50,
                'is_visible' => true,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    #[Test]
    public function core_table_of_content_parameters_cannot_be_deleted_or_renamed(): void
    {
        $admin = User::factory()->webmaster()->create();

        $locationParam = TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'display_location', 'parameter_value' => 'primary'],
            ['parameter_title' => 'Primary Bar', 'parameter_sort_order' => 1]
        );

        $this->actingAs($admin)
            ->deleteJson("/admin/table-of-contents/options/{$locationParam->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/options/{$locationParam->id}", [
                'parameter_mode' => 'display_location',
                'parameter_value' => 'renamed_primary',
                'parameter_title' => 'Primary Bar',
                'parameter_sort_order' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Updating display label while keeping parameter_mode & parameter_value intact succeeds
        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/options/{$locationParam->id}", [
                'parameter_mode' => 'display_location',
                'parameter_value' => 'primary',
                'parameter_title' => 'Primary Navigation Bar',
                'parameter_sort_order' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    #[Test]
    public function deleting_custom_lexicon_locale_reverts_global_and_user_preferences_to_gb(): void
    {
        $admin = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create();
        $member->setAttr('lexicon_version', 'fr');

        Configuration::updateOrCreate(
            ['configuration_token' => 'global_lexicon_setting'],
            ['configuration_payload' => 'fr']
        );

        LexiconCodex::updateOrCreate(
            ['semantic_token' => 'test_hardening_sample'],
            [
                'prefix_group_title' => 'test',
                'group_title' => 'hardening',
                'default_lexicon_string' => 'Sample',
                'translation_payloads' => ['gb' => 'Sample', 'fr' => 'Exemple'],
            ]
        );

        $this->actingAs($admin)
            ->deleteJson('/admin/lexicon-codex/language/fr')
            ->assertOk()
            ->assertJsonPath('data.fallback_locale', 'gb');

        $this->assertSame(
            'gb',
            Configuration::where('configuration_token', 'global_lexicon_setting')->value('configuration_payload')
        );
        $this->assertSame('gb', $member->fresh()->getAttr('lexicon_version'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'lexicon.language_deleted',
            'user_id' => $admin->id,
        ]);
    }

    #[Test]
    public function clearing_non_gb_locale_requires_confirmation_and_clearing_gb_preserves_other_locales(): void
    {
        $admin = User::factory()->webmaster()->create();

        $entry = LexiconCodex::updateOrCreate(
            ['semantic_token' => 'test_clear_guard_sample'],
            [
                'prefix_group_title' => 'test',
                'group_title' => 'clear',
                'default_lexicon_string' => 'Hello',
                'translation_payloads' => ['gb' => 'Hello', 'de' => 'Hallo'],
            ]
        );

        // 1. Clearing non-gb without confirmed=true must fail with 422
        $this->actingAs($admin)
            ->deleteJson('/admin/lexicon-codex/language/de/clear')
            ->assertStatus(422)
            ->assertJsonPath('data.requires_confirmation', true);

        // 2. Clearing gb must NOT truncate other languages ('de' stays intact)
        $this->actingAs($admin)
            ->deleteJson('/admin/lexicon-codex/language/gb/clear')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $refreshed = $entry->fresh();
        $this->assertNotNull($refreshed);
        $this->assertArrayNotHasKey('gb', $refreshed->translation_payloads);
        $this->assertSame('Hallo', $refreshed->translation_payloads['de'] ?? null);

        // 3. Clearing non-gb WITH confirmed=true succeeds
        $this->actingAs($admin)
            ->deleteJson('/admin/lexicon-codex/language/de/clear', ['confirmed' => true])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }
}
