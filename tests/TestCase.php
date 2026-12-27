<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Book;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\ThematicBinding;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Base test case for the MOWS Engine PHPUnit test suite.
 *
 * Seeds the shared MOWS test environment ONCE per PHPUnit process inside a single
 * DB::transaction() before DatabaseTransactions begins, eliminating redundant
 * per-test queries and InnoDB auto-commit disk flushes.
 *
 * Pure Blade or zero-database Unit tests should opt out by setting:
 * `protected bool $seedMowsEnvironment = false;`
 */
abstract class TestCase extends BaseTestCase
{
    /**
     * Tracks whether the baseline MOWS test environment has been seeded in this PHPUnit process.
     */
    protected static bool $mowsEnvironmentSeeded = false;

    /**
     * Whether this test class requires the shared MOWS roles, permissions, default skin, and system Books.
     */
    protected bool $seedMowsEnvironment = true;

    /**
     * Seed the baseline environment ONCE before DatabaseTransactions starts its transaction.
     *
     * @return array<class-string, class-string>
     */
    protected function setUpTraits(): array
    {
        if ($this->seedMowsEnvironment && ! static::$mowsEnvironmentSeeded) {
            $this->seedMowsTestEnvironment();
            static::$mowsEnvironmentSeeded = true;
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);

        if ($this->seedMowsEnvironment) {
            Cache::flush();
            $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /**
     * Seed the baseline MOWS test environment (default skin, Spatie roles/permissions,
     * shared Test Grid, and canonical system Books) in a single transaction.
     */
    protected function seedMowsTestEnvironment(): void
    {
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function (): void {
            ThematicBinding::firstOrCreate(
                ['directory_name' => 'default'],
                [
                    'binding_title' => 'Default',
                    'package_version' => '1.0',
                    'is_active' => true,
                    'is_global_default' => true,
                ]
            );

            $permissions = [
                // Core admin & governance
                'access-admin',
                'access_admin',
                'view_audit_logs',
                'manage_content_reports',
                'manage_users',
                'manage_roles',
                'manage_access_clearance_roles',
                'manage_settings',
                'manage_configurations',
                'manage_registration_lock',
                'manage_feature_packs',
                'manage_backups',
                'bypass_content_shield',

                // Petitions & roster (Track 2 compatibility during consolidation)
                'petitions_view',
                'petitions_evaluate',
                'petitions_approve',
                'manage_petitions',
                'applications_view',
                'applications_vote',
                'applications_approve',
                'manage_applications',
                'manage_roster_assignments',
                'manage_persona_assignments',
                'manage_manifest_structure',
                'manage_sections',
                'manage_divisions',
                'manage_ranks',
                'manage_insignia',
                'manage_awards',
                'manage_distinctions',
                'issue_awards',
                'publish_award',
                'manage_service_records',
                'manage_chronological_registers',
                'issue_service_records',
                'publish_service_records',

                // Publications, stories & lore
                'manage_publications',
                'manage_stories',
                'manage_story',
                'manage_story_arcs',
                'edit_folio',
                'publish_folio',
                'edit_chapter',
                'publish_chapter',
                'edit_book',
                'publish_book',
                'edit_bookcase',
                'publish_bookcase',
                'content_shield',
                'manage_bulletins',
                'manage_news',
                'publish_news',
                'manage_encyclopedia_codex',
                'manage_wiki',
                'manage_lineage_catalogues',
                'manage_assets',

                // Site builder & localisation
                'manage_books',
                'manage_pages',
                'manage_table_of_contents',
                'manage_navigation',
                'manage_metadata',
                'manage_forms',
                'manage_thematic_bindings',
                'manage_themes',
                'manage_lexicon_codex',
                'manage_lexicon',
            ];

            foreach ($permissions as $permissionName) {
                Permission::firstOrCreate([
                    'name' => $permissionName,
                    'guard_name' => 'web',
                ]);
            }

            $webmasterRole = Role::firstOrCreate(['name' => 'webmaster', 'guard_name' => 'web']);
            $seniorUserRole = Role::firstOrCreate(['name' => 'senior user', 'guard_name' => 'web']);
            $userRole = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
            Role::firstOrCreate(['name' => 'guest', 'guard_name' => 'web']);

            $webmasterRole->syncPermissions($permissions);
            $seniorUserRole->syncPermissions($permissions);
            $userRole->syncPermissions([
                'edit_folio',
                'publish_folio',
                'edit_chapter',
                'publish_chapter',
                'content_shield',
                'bypass_content_shield',
            ]);

            $grid = Grid::firstOrCreate(
                ['grid_title' => 'Test Grid'],
                ['grid_synopsis' => 'Shared grid fixture for feature tests.']
            );

            $gridModuleTitles = [
                'header',
                'nav',
                'page_header',
                'page_action',
                'Content',
                'Top',
                'Middle',
                'Bottom',
                'SideBar',
                'WelcomePanel',
                'UnreadMessages',
                'DraftChapters',
                'ProfileInformation',
                'UpdatePassword',
                'DeleteAccount',
                'footer',
                'code',
            ];

            foreach ($gridModuleTitles as $sortOrder => $title) {
                GridModule::firstOrCreate(
                    [
                        'grid_id' => $grid->id,
                        'grid_module_title' => $title,
                    ],
                    [
                        'column_span' => 12,
                        'row_span' => 1,
                        'grid_module_sort_order' => $sortOrder,
                    ]
                );
            }

            $books = [
                // Public & member Books
                '/' => 'Landing',
                '/dashboard' => 'Dashboard',
                '/folios/create' => 'Write Folio',
                '/chapters/create' => 'Write Chapter',
                '/correspondence' => 'Correspondence',
                '/messenger' => 'Messages',

                // Canonical & legacy Admin Books
                '/admin' => 'Command Centre',
                '/admin/command-centre' => 'Command Centre',
                '/admin/candidate-petitions' => 'Candidate Petitions',
                '/admin/applications' => 'Candidate Petitions',
                '/admin/content-reports' => 'Content Reports',
                '/admin/audit-logs' => 'Administrative Audit Trail',
                '/admin/error-logs' => 'Error Log Viewer',
                '/admin/users' => 'Users',
                '/admin/access-clearance-roles' => 'Access Clearance Roles',
                '/admin/roles' => 'Access Clearance Roles',
                '/admin/volumes' => 'Volumes',
                '/admin/story' => 'Story',
                '/admin/bulletins' => 'Bulletins',
                '/admin/news' => 'News',
                '/admin/encyclopedia-codex' => 'Encyclopedia Codex',
                '/admin/wiki' => 'Wiki',
                '/admin/lineage-catalogues' => 'Lineage Catalogues',
                '/admin/assets' => 'Media & Asset Library',
                '/admin/divisions' => 'Divisions & Assignments',
                '/admin/sections' => 'Sections',
                '/admin/insignia' => 'Insignia',
                '/admin/ranks' => 'Ranks',
                '/admin/distinctions' => 'Distinctions',
                '/admin/awards' => 'Awards',
                '/admin/chronological-registers' => 'Chronological Registers',
                '/admin/service-records' => 'Service Records',
                '/admin/books' => 'Books & Grids',
                '/admin/books-grid-builder' => 'Books Grid Builder',
                '/admin/table-of-contents' => 'Table of Contents',
                '/admin/table-of-contents/options' => 'Table of Contents Parameters',
                '/admin/navigation' => 'Navigation',
                '/admin/navigation/options' => 'Navigation Options',
                '/admin/metadata' => 'Metadata & Forms Hub',
                '/admin/forms' => 'Forms',
                '/admin/thematic-bindings' => 'Thematic Bindings',
                '/admin/themes' => 'Themes',
                '/admin/lexicon-codex' => 'Lexicon Codex',
                '/admin/lexicon' => 'Lexicon',
                '/admin/configurations' => 'Global Configurations',
                '/admin/settings' => 'Settings',
            ];

            foreach ($books as $bookUrl => $bookTitle) {
                $book = Book::firstOrCreate(
                    ['book_url' => $bookUrl],
                    [
                        'book_title' => $bookTitle,
                        'is_published' => true,
                        'grid_id' => $grid->id,
                    ]
                );

                $existingFlags = $book->getAttrsArray();
                $missingFlags = [];

                foreach (Book::defaultLayoutAttributesForUrl($bookUrl) as $flagKey => $flagDefault) {
                    if (! isset($existingFlags[$flagKey]) || trim((string) $existingFlags[$flagKey]) === '') {
                        $missingFlags[$flagKey] = $flagDefault;
                    }
                }

                if ($missingFlags !== []) {
                    $book->setAttrs($missingFlags);
                }
            }
        });

        Cache::flush();
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
