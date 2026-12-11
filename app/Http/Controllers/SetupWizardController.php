<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Configuration;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\Module;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use PDO;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SetupWizardController extends Controller
{
    public function index(): View
    {
        $manifest = $this->readStarterManifest();
        $selectedTheme = (string) ($manifest['directory_name'] ?? 'default');

        $requirements = [
            'php_8_3_plus' => version_compare(PHP_VERSION, '8.3.0', '>='),
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'mbstring' => extension_loaded('mbstring'),
            'openssl' => extension_loaded('openssl'),
            'curl' => extension_loaded('curl'),
            'fileinfo' => extension_loaded('fileinfo'),
            'gd' => extension_loaded('gd'),
            'zip' => extension_loaded('zip'),
            'storage_writable' => is_writable(storage_path()),
            'cache_writable' => is_writable(base_path('bootstrap/cache')),
        ];

        $allRequirementsPassed = ! in_array(false, $requirements, true);

        $availableSkins = File::isDirectory(public_path('skins'))
            ? collect(File::directories(public_path('skins')))
                ->map(fn (string $dir): string => basename($dir))
                ->values()
                ->all()
            : ['default'];

        if (empty($availableSkins)) {
            $availableSkins = ['default'];
        }

        return view('setup.wizard', compact(
            'manifest',
            'selectedTheme',
            'requirements',
            'allRequirementsPassed',
            'availableSkins'
        ));
    }

    public function configureDatabase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'db_host' => 'required|string|max:255',
            'db_port' => 'required|string|max:10',
            'db_database' => 'required|string|max:255',
            'db_username' => 'required|string|max:255',
            'db_password' => 'nullable|string|max:255',
            'app_name' => 'required|string|max:255',
            'app_url' => 'required|url|max:255',
        ]);

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $validated['db_host'],
                $validated['db_port'],
                $validated['db_database']
            );

            new PDO($dsn, $validated['db_username'], (string) ($validated['db_password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => lexicon('msg_Setup_DbConnectionFailed', 'Database connection failed: ' . $e->getMessage()),
                'data' => null,
                'redirect' => null,
            ], 422);
        }

        $envPath = base_path('.env');
        $examplePath = base_path('.env.example');

        if (! File::exists($envPath) && File::exists($examplePath)) {
            File::copy($examplePath, $envPath);
        }

        $envContent = File::exists($envPath)
            ? (string) File::get($envPath)
            : "APP_NAME=\"MOWS Engine\"\nAPP_ENV=production\nAPP_KEY=\nAPP_DEBUG=false\nAPP_URL=http://localhost\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=mows\nDB_USERNAME=root\nDB_PASSWORD=\nSESSION_DRIVER=file\nCACHE_STORE=file\nQUEUE_CONNECTION=sync\nFILESYSTEM_DISK=local\n";

        $replacements = [
            'APP_NAME' => '"' . str_replace('"', '', (string) $validated['app_name']) . '"',
            'APP_URL' => (string) $validated['app_url'],
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) $validated['db_host'],
            'DB_PORT' => (string) $validated['db_port'],
            'DB_DATABASE' => (string) $validated['db_database'],
            'DB_USERNAME' => (string) $validated['db_username'],
            'DB_PASSWORD' => '"' . str_replace('"', '', (string) ($validated['db_password'] ?? '')) . '"',
            'SESSION_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ];

        foreach ($replacements as $key => $val) {
            // Match both active keys and commented-out keys from .env.example (# DB_HOST=...)
            if (preg_match("/^#?\s*{$key}=.*/m", $envContent)) {
                $envContent = preg_replace("/^#?\s*{$key}=.*/m", "{$key}={$val}", $envContent, 1) ?? $envContent;
            } else {
                $envContent .= "\n{$key}={$val}";
            }
        }

        File::put($envPath, $envContent);

        config([
            'app.name' => $validated['app_name'],
            'app.url' => $validated['app_url'],
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $validated['db_host'],
            'database.connections.mysql.port' => $validated['db_port'],
            'database.connections.mysql.database' => $validated['db_database'],
            'database.connections.mysql.username' => $validated['db_username'],
            'database.connections.mysql.password' => (string) ($validated['db_password'] ?? ''),
            'session.driver' => 'file',
            'cache.default' => 'file',
        ]);

        DB::purge('mysql');
        DB::setDefaultConnection('mysql');
        DB::reconnect('mysql');

        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }

            if (empty(config('app.key'))) {
                Artisan::call('key:generate', ['--force' => true]);
            }

            // Native PHP PDO schema import (zero proc_open / mysql CLI dependency for shared hosting)
            $schemaDumpPath = database_path('schema/mysql-schema.sql');
            if (! Schema::connection('mysql')->hasTable('users')) {
                if (! File::exists($schemaDumpPath)) {
                    throw new \RuntimeException('Baseline schema file missing: database/schema/mysql-schema.sql was not found.');
                }

                $this->importSchemaDumpViaPdo($schemaDumpPath);
            }

            // Run delta migrations only if migration files are bundled
            if (File::isDirectory(database_path('migrations')) && ! empty(File::glob(database_path('migrations/*.php')))) {
                Artisan::call('migrate', ['--force' => true]);
            }
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => lexicon('msg_Setup_MigrationFailed', 'Database migration failed: ' . $e->getMessage()),
                'data' => null,
                'redirect' => null,
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => lexicon('msg_Setup_DatabaseReady', 'Database configured and schema imported successfully.'),
            'data' => ['app_name' => $validated['app_name']],
            'redirect' => null,
        ], 200);
    }

    public function complete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'skin_directory' => 'nullable|string|max:100',
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|max:255',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $manifest = $this->readStarterManifest();
        $skinDir = basename((string) ($validated['skin_directory'] ?? ($manifest['directory_name'] ?? 'default')));

        $webmasterUser = null;

        DB::transaction(function () use ($validated, $skinDir, &$webmasterUser): void {
            ThematicBinding::query()->update(['is_global_default' => 0]);

            ThematicBinding::updateOrCreate(
                ['directory_name' => $skinDir],
                [
                    'binding_title' => ucwords(str_replace(['_', '-'], ' ', $skinDir)),
                    'package_version' => '1.0',
                    'is_active' => 1,
                    'is_global_default' => 1,
                ]
            );

            $webmasterRole = $this->seedRolesAndPermissions();
            $this->seedBlankCoreBaseline();

            $user = User::updateOrCreate(
                ['email' => strtolower(trim((string) $validated['admin_email']))],
                [
                    'name' => trim((string) $validated['admin_name']),
                    'password' => Hash::make((string) $validated['password']),
                ]
            );

            $user->syncRoles([$webmasterRole]);
            $webmasterUser = $user;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        File::ensureDirectoryExists(storage_path('framework'));
        File::put(storage_path('framework/installed.lock'), json_encode([
            'installed_at' => now()->toIso8601String(),
            'skin' => $skinDir,
        ], JSON_PRETTY_PRINT));

        Cache::flush();

        if ($webmasterUser instanceof User) {
            Auth::login($webmasterUser);
            $request->session()->regenerate();
        }

        return response()->json([
            'status' => 'success',
            'message' => lexicon('msg_Setup_Complete', 'MOWS Engine installation complete.'),
            'data' => ['skin' => $skinDir],
            'redirect' => url('/'),
        ], 200);
    }

    /**
     * Seed canonical Digital Library Spatie permissions and baseline roles,
     * granting full clearance to the webmaster role.
     */
    private function seedRolesAndPermissions(): Role
    {
        $canonicalPermissions = [
            'access_admin',
            'petitions_view',
            'petitions_evaluate',
            'petitions_approve',
            'manage_petitions',
            'manage_persona_assignments',
            'issue_chronological_registers',
            'issue_distinctions',
            'manage_division_catalogues',
            'manage_divisions',
            'manage_insignia',
            'manage_distinctions',
            'manage_chronological_registers',
            'publish_distinctions',
            'publish_chronological_registers',
            'publish_bulletins',
            'manage_bulletins',
            'manage_publication_arcs',
            'manage_publications',
            'edit_folio',
            'publish_folio',
            'edit_volume',
            'publish_volume',
            'edit_shelf',
            'publish_shelf',
            'content_shield',
            'manage_books',
            'manage_metadata',
            'manage_lexicon_codex',
            'manage_thematic_bindings',
            'manage_table_of_contents',
            'manage_configurations',
            'manage_access_clearance_roles',
            'manage_users',
            'manage_encyclopedia_codex',
            'manage_assets',
            'manage_lineage_catalogues',
        ];

        $permissionModels = [];
        foreach ($canonicalPermissions as $permissionName) {
            $permissionModels[] = Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $webmasterRole = Role::firstOrCreate([
            'name' => 'webmaster',
            'guard_name' => 'web',
        ]);
        $webmasterRole->syncPermissions($permissionModels);

        Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'guest', 'guard_name' => 'web']);

        return $webmasterRole;
    }

    /**
     * Seed Blank Core configurations, core grids, dynamic '/' landing page,
     * admin books, and modular Table of Contents navigation links.
     */
    private function seedBlankCoreBaseline(): void
    {
        $siteTitle = (string) config('app.name', 'MOWS Engine');

        // 1. Baseline Global Configurations
        $defaultConfigurations = [
            'site_title' => $siteTitle,
            'global_lexicon_setting' => 'gb',
            'theme_governance' => 'user_choice',
            'ai_mode' => 'off',
            'character_limit_enforced' => 'true',
            'rejection_protocol' => 'soft_lock',
            'content_shield_bypass' => 'locked',
            'inactivity_threshold_days' => '30',
            'approval_review_mode' => 'single',
            'notifications_discord_enabled' => '0',
            'notifications_email_enabled' => '0',
            'notifications_pm_enabled' => '0',
        ];

        foreach ($defaultConfigurations as $token => $payload) {
            Configuration::firstOrCreate(
                ['configuration_token' => $token],
                ['configuration_payload' => $payload]
            );
        }

        // 2. Core Grids & Grid Module Slots
        $fullWidthGrid = Grid::firstOrCreate(
            ['grid_title' => 'Full Width'],
            ['grid_synopsis' => 'Single full-width 12-column layout.']
        );

        $fullWidthContentSlot = GridModule::firstOrCreate(
            ['grid_id' => $fullWidthGrid->id, 'grid_module_title' => 'Content'],
            ['column_span' => 12, 'row_span' => 12, 'grid_module_sort_order' => 0]
        );

        $twoBlockGrid = Grid::firstOrCreate(
            ['grid_title' => '2 Block'],
            ['grid_synopsis' => 'Stacked top and bottom administrative layout.']
        );
        GridModule::firstOrCreate(
            ['grid_id' => $twoBlockGrid->id, 'grid_module_title' => 'Top'],
            ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 0]
        );
        GridModule::firstOrCreate(
            ['grid_id' => $twoBlockGrid->id, 'grid_module_title' => 'Bottom'],
            ['column_span' => 12, 'row_span' => 1, 'grid_module_sort_order' => 1]
        );

        $threeBlockGrid = Grid::firstOrCreate(
            ['grid_title' => '3 Block'],
            ['grid_synopsis' => 'Stacked top, middle, and bottom administrative layout.']
        );
        GridModule::firstOrCreate(
            ['grid_id' => $threeBlockGrid->id, 'grid_module_title' => 'Top'],
            ['column_span' => 12, 'row_span' => 4, 'grid_module_sort_order' => 0]
        );
        GridModule::firstOrCreate(
            ['grid_id' => $threeBlockGrid->id, 'grid_module_title' => 'Middle'],
            ['column_span' => 12, 'row_span' => 4, 'grid_module_sort_order' => 1]
        );
        GridModule::firstOrCreate(
            ['grid_id' => $threeBlockGrid->id, 'grid_module_title' => 'Bottom'],
            ['column_span' => 12, 'row_span' => 4, 'grid_module_sort_order' => 2]
        );

        $dashboardGrid = Grid::firstOrCreate(
            ['grid_title' => 'Dashboard'],
            ['grid_synopsis' => 'User Dashboard']
        );
        $dashboardSlots = [
            ['WelcomePanel', 12, 2, 0],
            ['ProfileInformation', 5, 6, 1],
            ['Content', 7, 6, 2],
            ['UpdatePassword', 5, 6, 3],
            ['Bottom', 7, 6, 4],
            ['DeleteAccount', 5, 6, 5],
        ];
        foreach ($dashboardSlots as [$slotTitle, $colSpan, $rowSpan, $sortOrder]) {
            GridModule::firstOrCreate(
                ['grid_id' => $dashboardGrid->id, 'grid_module_title' => $slotTitle],
                ['column_span' => $colSpan, 'row_span' => $rowSpan, 'grid_module_sort_order' => $sortOrder]
            );
        }

        // 3. Register Core Rich Text Document Module
        $documentModule = Module::firstOrCreate(
            ['module_token' => 'document'],
            [
                'module_title' => 'Rich Text Document',
                'module_default_settings' => [
                    'title' => '',
                    'content' => '<p>Start typing here...</p>',
                ],
            ]
        );

        // 4. Create Dynamic Landing Page ('/') linked to Full Width Grid
        $landingBook = Book::updateOrCreate(
            ['book_url' => '/'],
            [
                'book_title' => 'Landing',
                'is_published' => 1,
                'grid_id' => $fullWidthGrid->id,
            ]
        );

        $hasLandingModule = DB::table('book_modules')
            ->where('book_id', $landingBook->id)
            ->exists();

        if (! $hasLandingModule) {
            DB::table('book_modules')->insert([
                'book_id' => $landingBook->id,
                'module_id' => $documentModule->id,
                'grid_module_id' => $fullWidthContentSlot->id,
                'module_sort_order' => 0,
                'book_config' => json_encode([
                    'title' => $siteTitle,
                    'content' => '<h2>Welcome to ' . e($siteTitle) . '</h2><p>Your MOWS Engine installation is online. Open the navigation menu to access the Command Centre and customise your Books, Grids, and Thematic Bindings.</p>',
                ]),
                'access_clearance' => null,
                'is_visible' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 5. Seed Dashboard & Canonical Command Centre / Admin Books
        $coreBooks = [
            ['/dashboard', 'Dashboard', $dashboardGrid->id],
            ['/admin/command-centre', 'Command Centre', $threeBlockGrid->id],
            ['/admin/thematic-bindings', 'Thematic Bindings', $threeBlockGrid->id],
            ['/admin/configurations', 'Global Configurations', $threeBlockGrid->id],
            ['/admin/lexicon-codex', 'Lexicon Codex', $threeBlockGrid->id],
            ['/admin/bulletins', 'Bulletins', $twoBlockGrid->id],
            ['/admin/books', 'Books & Grids', $threeBlockGrid->id],
            ['/admin/books-grid-builder', 'Page Builder Edit', $twoBlockGrid->id],
            ['/admin/metadata', 'Metadata & Forms Hub', $twoBlockGrid->id],
            ['/admin/table-of-contents', 'Table of Contents', $fullWidthGrid->id],
            ['/admin/table-of-contents/options', 'Navigation Options', $fullWidthGrid->id],
            ['/admin/divisions', 'Divisions & Assignments', $fullWidthGrid->id],
            ['/admin/candidate-petitions', 'Candidate Petitions', $fullWidthGrid->id],
            ['/admin/insignia', 'Insignia Manager', $fullWidthGrid->id],
            ['/admin/distinctions', 'Distinctions Manager', $fullWidthGrid->id],
            ['/admin/users', 'User & Clearance Management', $fullWidthGrid->id],
            ['/admin/access-clearance-roles', 'Access Clearance Roles', $twoBlockGrid->id],
            ['/admin/volumes', 'Publications Manager', $threeBlockGrid->id],
            ['/admin/chronological-registers', 'Chronological Registers', $threeBlockGrid->id],
            ['/admin/encyclopedia-codex', 'Encyclopedia Codex', $threeBlockGrid->id],
            ['/admin/lineage-catalogues', 'Lineage Catalogues', $threeBlockGrid->id],
            ['/admin/assets', 'Assets', $fullWidthGrid->id],
        ];

        foreach ($coreBooks as [$bookUrl, $bookTitle, $gridId]) {
            Book::firstOrCreate(
                ['book_url' => $bookUrl],
                [
                    'book_title' => $bookTitle,
                    'is_published' => 1,
                    'grid_id' => $gridId,
                ]
            );
        }

        // 6. Seed Table of Contents Parameters (Locations, Clearances, 8 Modular Groups)
        $tocParameters = [
            ['display_location', 'primary', 'label_TableOfContents_Primary', 1],
            ['display_location', 'drawer', 'label_TableOfContents_Drawer', 2],
            ['access_clearance', 'public', 'label_vis_public', 0],
            ['access_clearance', 'guest', 'label_vis_guest', 1],
            ['access_clearance', 'auth', 'label_vis_auth', 2],
            ['access_clearance', 'admin', 'label_vis_admin', 3],
            ['access_clearance', 'super_admin', 'label_Clearance_SuperAdmin', 4],
            ['group', 'Public', 'label_TableOfContents_GroupPublic', 0],
            ['group', 'Member Desk', 'label_TableOfContents_GroupMember', 10],
            ['group', 'Command & Governance', 'label_TableOfContents_GroupCommand', 20],
            ['group', 'Publications & Lore', 'label_TableOfContents_GroupPublicationsLore', 30],
            ['group', 'Organisation & Roster', 'label_TableOfContents_GroupOrganisation', 40],
            ['group', 'Site Builder', 'label_TableOfContents_GroupSiteBuilder', 50],
            ['group', 'System & Bridges', 'label_TableOfContents_GroupSystemBridges', 60],
            ['group', 'Help & Reference', 'label_TableOfContents_GroupHelp', 70],
        ];

        foreach ($tocParameters as [$mode, $value, $label, $sortOrder]) {
            TableOfContentParameter::firstOrCreate(
                ['parameter_mode' => $mode, 'parameter_value' => $value],
                ['parameter_label' => $label, 'parameter_sort_order' => $sortOrder]
            );
        }

        // 7. Seed Primary Landing Link & Admin Drawer Links
        $tocEntries = [
            // Primary Bar
            ['public_label_Landing', '/', 'Public', 0, 'primary', 'public', null, 10],

            // Drawer: Member Desk
            ['public_label_Dashboard', '/dashboard', 'Member Desk', 10, 'drawer', 'auth', null, 10],

            // Drawer: Command & Governance
            ['admin_label_CommandCentre', '/admin/command-centre', 'Command & Governance', 20, 'drawer', 'admin', 'access_admin', 10],
            ['admin_label_CandidatePetitions', '/admin/candidate-petitions', 'Command & Governance', 20, 'drawer', 'admin', 'petitions_view', 20],
            ['admin_label_Users', '/admin/users', 'Command & Governance', 20, 'drawer', 'admin', 'manage_users', 30],
            ['admin_label_AccessClearanceRoles', '/admin/access-clearance-roles', 'Command & Governance', 20, 'drawer', 'admin', 'manage_access_clearance_roles', 40],

            // Drawer: Publications & Lore
            ['admin_label_Publication', '/admin/volumes', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_publications', 10],
            ['admin_label_Bulletins', '/admin/bulletins', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_bulletins', 30],
            ['admin_label_EncyclopediaCodex', '/admin/encyclopedia-codex', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_encyclopedia_codex', 40],
            ['admin_label_LineageCatalogues', '/admin/lineage-catalogues', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_lineage_catalogues', 50],
            ['admin_label_Assets', '/admin/assets', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_assets', 80],

            // Drawer: Organisation & Roster
            ['admin_label_Divisions', '/admin/divisions', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_divisions', 10],
            ['admin_label_Insignia', '/admin/insignia', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_insignia', 20],
            ['admin_label_Distinctions', '/admin/distinctions', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_distinctions', 30],
            ['admin_label_ChronologicalRegisters', '/admin/chronological-registers', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_chronological_registers', 40],

            // Drawer: Site Builder
            ['admin_label_Books', '/admin/books', 'Site Builder', 50, 'drawer', 'admin', 'manage_books', 10],
            ['admin_label_TableOfContents', '/admin/table-of-contents', 'Site Builder', 50, 'drawer', 'admin', 'manage_table_of_contents', 20],
            ['admin_label_Metadata', '/admin/metadata', 'Site Builder', 50, 'drawer', 'admin', 'manage_metadata', 30],
            ['admin_label_ThematicBindings', '/admin/thematic-bindings', 'Site Builder', 50, 'drawer', 'admin', 'manage_thematic_bindings', 40],
            ['admin_label_LexiconCodex', '/admin/lexicon-codex', 'Site Builder', 50, 'drawer', 'admin', 'manage_lexicon_codex', 50],

            // Drawer: System & Bridges
            ['admin_label_Configurations', '/admin/configurations', 'System & Bridges', 60, 'drawer', 'admin', 'manage_configurations', 10],
        ];

        foreach ($tocEntries as [$key, $url, $group, $groupOrder, $location, $clearance, $permission, $entryOrder]) {
            TableOfContent::firstOrCreate(
                ['destination_url' => $url, 'display_location' => $location],
                [
                    'translation_code_key' => $key,
                    'group_title' => $group,
                    'group_sort_order' => $groupOrder,
                    'access_clearance' => $clearance,
                    'required_permission' => $permission,
                    'window_target' => '_self',
                    'entry_sort_order' => $entryOrder,
                    'parent_entry_id' => null,
                    'is_visible' => 1,
                ]
            );
        }
    }

    /**
     * Execute a mysqldump schema file natively via PDO so shared hosts without proc_open()
     * can bootstrap a blank database directly from the Setup Wizard.
     */
    private function importSchemaDumpViaPdo(string $path): void
    {
        $sql = (string) File::get($path);
        $connection = DB::connection('mysql');

        $connection->unprepared('SET FOREIGN_KEY_CHECKS=0;');

        try {
            $statement = '';
            $inSingleQuote = false;
            $inDoubleQuote = false;
            $inBacktick = false;
            $length = strlen($sql);

            for ($i = 0; $i < $length; $i++) {
                $char = $sql[$i];
                $next = $i + 1 < $length ? $sql[$i + 1] : '';

                // Skip single-line comments (-- or #) when outside quotes
                if (! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick) {
                    if (($char === '-' && $next === '-') || $char === '#') {
                        while ($i < $length && $sql[$i] !== "\n") {
                            $i++;
                        }
                        continue;
                    }

                    // Skip standard /* ... */ block comments (preserve MySQL conditional /*! ... */)
                    if ($char === '/' && $next === '*' && ($i + 2 >= $length || $sql[$i + 2] !== '!')) {
                        $i += 2;
                        while ($i + 1 < $length && ! ($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                            $i++;
                        }
                        $i++;
                        continue;
                    }
                }

                // Track string and identifier quotes with backslash escape handling
                if ($char === '\\' && ($inSingleQuote || $inDoubleQuote)) {
                    $statement .= $char . $next;
                    $i++;
                    continue;
                }

                if ($char === "'" && ! $inDoubleQuote && ! $inBacktick) {
                    $inSingleQuote = ! $inSingleQuote;
                } elseif ($char === '"' && ! $inSingleQuote && ! $inBacktick) {
                    $inDoubleQuote = ! $inDoubleQuote;
                } elseif ($char === '`' && ! $inSingleQuote && ! $inDoubleQuote) {
                    $inBacktick = ! $inBacktick;
                }

                if ($char === ';' && ! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick) {
                    $trimmed = trim($statement);
                    $statement = '';

                    if ($trimmed === '') {
                        continue;
                    }

                    // Skip commands that restricted shared-hosting MySQL users cannot execute
                    if (preg_match('/^(LOCK\s+TABLES|UNLOCK\s+TABLES|SET\s+@@)/i', $trimmed)) {
                        continue;
                    }

                    $connection->unprepared($trimmed . ';');
                } else {
                    $statement .= $char;
                }
            }

            $remaining = trim($statement);
            if ($remaining !== '' && ! preg_match('/^(LOCK\s+TABLES|UNLOCK\s+TABLES|SET\s+@@)/i', $remaining)) {
                $connection->unprepared($remaining . ';');
            }
        } finally {
            $connection->unprepared('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    private function readStarterManifest(): array
    {
        $manifestPath = base_path('mows_manifest.json');
        if (! File::exists($manifestPath)) {
            return [];
        }

        return json_decode((string) File::get($manifestPath), true) ?: [];
    }
}