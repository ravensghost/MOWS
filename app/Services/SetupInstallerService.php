<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Book;
use App\Models\BookModule;
use App\Models\Configuration;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\Module;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Coordinates zero-SSH First-Run Setup Wizard operations: `.env` parsing and
 * escaping, native PDO `mysql-schema.sql` import, Host Transfer / Re-Link
 * detection, and Blank Core baseline seeding.
 */
class SetupInstallerService
{
    /**
     * Read the bundled starter-pack manifest (`pack_manifest.json` or legacy `mows_manifest.json`).
     *
     * @return array<string, mixed>
     */
    public function readStarterManifest(): array
    {
        foreach (['pack_manifest.json', 'mows_manifest.json'] as $filename) {
            $manifestPath = base_path($filename);
            if (File::exists($manifestPath)) {
                return json_decode((string) File::get($manifestPath), true) ?: [];
            }
        }

        return [];
    }

    /**
     * Detect whether the active database already contains a populated `users` table
     * with at least one existing Webmaster account (triggering Host Transfer / Re-Link Mode).
     */
    public function detectExistingWebmasterDatabase(): bool
    {
        try {
            if (! Schema::hasTable('users')) {
                return false;
            }

            if (DB::table('users')->where('role', 'webmaster')->exists()) {
                return true;
            }

            if (Schema::hasTable('roles') && Schema::hasTable('model_has_roles')) {
                $webmasterRoleId = DB::table('roles')
                    ->where('name', 'webmaster')
                    ->where('guard_name', 'web')
                    ->value('id');

                if ($webmasterRoleId !== null) {
                    return DB::table('model_has_roles')
                        ->where('role_id', $webmasterRoleId)
                        ->exists();
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    /**
     * Safely escape and format a single `.env` value so characters such as #, $, ", \, or spaces
     * never corrupt `.env` parsing.
     */
    public function formatEnvValue(string $value, bool $alwaysQuote = false): string
    {
        $clean = str_replace(["\r", "\n"], '', $value);

        if ($clean === '') {
            return $alwaysQuote ? '""' : '';
        }

        $needsQuotes = $alwaysQuote || (bool) preg_match('/[\s#"\'\\\\$=]/', $clean);
        if (! $needsQuotes) {
            return $clean;
        }

        $escaped = str_replace(
            ['\\', '"', '$'],
            ['\\\\', '\\"', '\\$'],
            $clean
        );

        return '"'.$escaped.'"';
    }

    /**
     * Apply key=value replacements to an `.env` file string, matching active or commented keys.
     *
     * @param  array<string, string>  $replacements
     */
    public function applyEnvReplacements(string $envContent, array $replacements): string
    {
        foreach ($replacements as $key => $val) {
            $pattern = "/^#?\\s*{$key}=.*/m";
            if (preg_match($pattern, $envContent)) {
                $envContent = preg_replace_callback(
                    $pattern,
                    static fn (): string => "{$key}={$val}",
                    $envContent,
                    1
                ) ?? $envContent;
            } else {
                $envContent = rtrim($envContent, "\r\n")."\n{$key}={$val}\n";
            }
        }

        return $envContent;
    }

    /**
     * Parse key=value pairs from an existing `.env` file without mutating process environment globals.
     *
     * @return array<string, string>
     */
    public function readEnvValues(string $envPath): array
    {
        if (! File::exists($envPath)) {
            return [];
        }

        $values = [];
        $lines = preg_split('/\r\n|\r|\n/', (string) File::get($envPath)) ?: [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || ! str_contains($trimmed, '=')) {
                continue;
            }

            [$key, $rawValue] = explode('=', $trimmed, 2);
            $key = trim($key);
            $rawValue = trim($rawValue);

            if ($key === '') {
                continue;
            }

            if (strlen($rawValue) >= 2 && str_starts_with($rawValue, '"') && str_ends_with($rawValue, '"')) {
                $inner = substr($rawValue, 1, -1);
                $values[$key] = str_replace(['\\$', '\\"', '\\\\'], ['$', '"', '\\'], $inner);
            } elseif (strlen($rawValue) >= 2 && str_starts_with($rawValue, "'") && str_ends_with($rawValue, "'")) {
                $values[$key] = substr($rawValue, 1, -1);
            } else {
                $values[$key] = $rawValue;
            }
        }

        return $values;
    }

    /**
     * Execute a mysqldump schema file natively via PDO so shared hosts without proc_open()
     * can bootstrap a blank database directly from the Setup Wizard.
     */
    public function importSchemaDumpViaPdo(string $path): void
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

                if (! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick) {
                    if (($char === '-' && $next === '-') || $char === '#') {
                        while ($i < $length && $sql[$i] !== "\n") {
                            $i++;
                        }

                        continue;
                    }

                    if ($char === '/' && $next === '*' && ($i + 2 >= $length || $sql[$i + 2] !== '!')) {
                        $i += 2;
                        while ($i + 1 < $length && ! ($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                            $i++;
                        }
                        $i++;

                        continue;
                    }
                }

                if ($char === '\\' && ($inSingleQuote || $inDoubleQuote)) {
                    $statement .= $char.$next;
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

                    if (preg_match('/^(LOCK\s+TABLES|UNLOCK\s+TABLES|SET\s+@@)/i', $trimmed)) {
                        continue;
                    }

                    $connection->unprepared($trimmed.';');
                } else {
                    $statement .= $char;
                }
            }

            $remaining = trim($statement);
            if ($remaining !== '' && ! preg_match('/^(LOCK\s+TABLES|UNLOCK\s+TABLES|SET\s+@@)/i', $remaining)) {
                $connection->unprepared($remaining.';');
            }
        } finally {
            $connection->unprepared('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    /**
     * Seed canonical Digital Library Spatie permissions and baseline roles.
     */
    public function seedRolesAndPermissions(): Role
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
            'bypass_content_shield',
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
            'view_audit_logs',
            'manage_content_reports',
        ];

        $permissionModels = [];
        foreach ($canonicalPermissions as $permissionName) {
            $permissionModels[$permissionName] = Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $webmasterRole = Role::firstOrCreate([
            'name' => 'webmaster',
            'guard_name' => 'web',
        ]);
        $webmasterRole->syncPermissions(array_values($permissionModels));

        $userRole = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        $userRole->givePermissionTo([
            $permissionModels['edit_folio'],
            $permissionModels['publish_folio'],
            $permissionModels['bypass_content_shield'],
        ]);

        Role::firstOrCreate(['name' => 'guest', 'guard_name' => 'web']);

        return $webmasterRole;
    }

    /**
     * Seed Blank Core configurations, core grids, dynamic '/' landing page,
     * admin books, and modular Table of Contents navigation links.
     *
     * @param  array<string, string>  $configOverrides
     */
    public function seedBlankCoreBaseline(array $configOverrides = []): void
    {
        $siteTitle = (string) config('app.name', 'MOWS Engine');

        $defaultConfigurations = array_merge([
            'site_title' => $siteTitle,
            'global_lexicon_setting' => 'gb',
            'theme_governance' => 'user_choice',
            'minimum_joining_age' => '13',
            'rating_language_max' => '2',
            'rating_sex_max' => '1',
            'rating_violence_max' => '2',
            'ai_policy_rating' => '0-0-0',
            'ai_mode' => 'off',
            'character_limit_enforced' => 'true',
            'rejection_protocol' => 'soft_lock',
            'content_shield_bypass' => 'locked',
            'inactivity_threshold_days' => '30',
            'approval_review_mode' => 'single',
            'notifications_discord_enabled' => '0',
            'notifications_email_enabled' => '0',
            'notifications_pm_enabled' => '0',
            'critical_error_alerts_enabled' => '0',
            'client_error_reporting_enabled' => '0',
        ], $configOverrides);

        foreach ($defaultConfigurations as $token => $payload) {
            Configuration::updateOrCreate(
                ['configuration_token' => $token],
                ['configuration_payload' => (string) $payload]
            );
        }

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

        $documentModule = Module::firstOrCreate(
            ['module_token' => 'document'],
            [
                'module_title' => 'Rich Text Document',
                'default_settings' => [
                    'title' => '',
                    'content' => '<p>Start typing here...</p>',
                ],
            ]
        );

        if (empty($documentModule->default_settings)) {
            $documentModule->update([
                'default_settings' => [
                    'title' => '',
                    'content' => '<p>Start typing here...</p>',
                ],
            ]);
        }

        $landingBook = Book::updateOrCreate(
            ['book_url' => '/'],
            [
                'book_title' => 'Landing',
                'is_published' => 1,
                'grid_id' => $fullWidthGrid->id,
            ]
        );

        $landingBook->setAttrs(array_merge(
            Book::defaultLayoutAttributesForUrl('/'),
            ['access_clearance' => 'public']
        ));

        $hasLandingModule = BookModule::where('book_id', $landingBook->id)->exists();

        if (! $hasLandingModule) {
            BookModule::create([
                'book_id' => $landingBook->id,
                'module_id' => $documentModule->id,
                'grid_module_id' => $fullWidthContentSlot->id,
                'module_sort_order' => 0,
                'is_visible' => true,
                'access_clearance' => 'public',
                'settings' => [
                    'title' => $siteTitle,
                    'content' => '<h2>Welcome to '.e($siteTitle).'</h2><p>Your MOWS Engine installation is online. Open the navigation menu to access the Command Centre and customise your Books, Grids, and Thematic Bindings.</p>',
                ],
            ]);
        }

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
            ['/admin/content-reports', 'Content Moderation & Reports', $fullWidthGrid->id],
            ['/admin/audit-logs', 'Administrative Audit Trail', $fullWidthGrid->id],
            ['/admin/error-logs', 'Error Log Viewer', $fullWidthGrid->id],
            ['/admin/volumes', 'Publications Manager', $threeBlockGrid->id],
            ['/admin/chronological-registers', 'Chronological Registers', $threeBlockGrid->id],
            ['/admin/encyclopedia-codex', 'Encyclopedia Codex', $threeBlockGrid->id],
            ['/admin/lineage-catalogues', 'Lineage Catalogues', $fullWidthGrid->id],
            ['/admin/assets', 'Assets', $fullWidthGrid->id],
        ];

        foreach ($coreBooks as [$bookUrl, $bookTitle, $gridId]) {
            $seededBook = Book::firstOrCreate(
                ['book_url' => $bookUrl],
                [
                    'book_title' => $bookTitle,
                    'is_published' => 1,
                    'grid_id' => $gridId,
                ]
            );

            $seededBook->setAttrs(array_merge(
                Book::defaultLayoutAttributesForUrl($bookUrl),
                ['access_clearance' => 'public']
            ));
        }

        // Ensure baseline grids include the 7 reserved shell slots
        foreach ([$fullWidthGrid, $twoBlockGrid, $threeBlockGrid, $dashboardGrid] as $baselineGrid) {
            $existingSlotTitles = GridModule::where('grid_id', $baselineGrid->id)
                ->pluck('grid_module_title')
                ->map(static fn ($t): string => strtolower(trim((string) $t)))
                ->all();
            $nextSort = (int) (GridModule::where('grid_id', $baselineGrid->id)->max('grid_module_sort_order') ?? -1);

            foreach (Book::RESERVED_SHELL_SLOTS as $slotTitle) {
                if (in_array(strtolower($slotTitle), $existingSlotTitles, true)) {
                    continue;
                }
                $nextSort++;
                GridModule::create([
                    'grid_id' => $baselineGrid->id,
                    'grid_module_title' => $slotTitle,
                    'column_span' => 12,
                    'row_span' => 1,
                    'grid_module_sort_order' => $nextSort,
                ]);
            }
        }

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
                ['parameter_title' => $label, 'parameter_sort_order' => $sortOrder]
            );
        }

        $tocEntries = [
            ['public_label_Landing', '/', 'Public', 0, 'primary', 'public', null, 10],
            ['public_label_Dashboard', '/dashboard', 'Member Desk', 10, 'drawer', 'auth', null, 10],
            ['admin_label_CommandCentre', '/admin/command-centre', 'Command & Governance', 20, 'drawer', 'admin', 'access_admin', 10],
            ['admin_label_CandidatePetitions', '/admin/candidate-petitions', 'Command & Governance', 20, 'drawer', 'admin', 'petitions_view', 20],
            ['admin_label_Users', '/admin/users', 'Command & Governance', 20, 'drawer', 'admin', 'manage_users', 30],
            ['admin_label_AccessClearanceRoles', '/admin/access-clearance-roles', 'Command & Governance', 20, 'drawer', 'admin', 'manage_access_clearance_roles', 40],
            ['admin_label_ContentReports', '/admin/content-reports', 'Command & Governance', 20, 'drawer', 'admin', 'manage_content_reports', 50],
            ['admin_label_AuditLogs', '/admin/audit-logs', 'Command & Governance', 20, 'drawer', 'admin', 'view_audit_logs', 60],
            ['admin_label_ErrorLogs', '/admin/error-logs', 'Command & Governance', 20, 'drawer', 'admin', 'view_audit_logs', 70],
            ['admin_label_Publication', '/admin/volumes', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_publications', 10],
            ['admin_label_Bulletins', '/admin/bulletins', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_bulletins', 30],
            ['admin_label_EncyclopediaCodex', '/admin/encyclopedia-codex', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_encyclopedia_codex', 40],
            ['admin_label_LineageCatalogues', '/admin/lineage-catalogues', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_lineage_catalogues', 50],
            ['admin_label_Assets', '/admin/assets', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_assets', 80],
            ['admin_label_Divisions', '/admin/divisions', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_divisions', 10],
            ['admin_label_Insignia', '/admin/insignia', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_insignia', 20],
            ['admin_label_Distinctions', '/admin/distinctions', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_distinctions', 30],
            ['admin_label_ChronologicalRegisters', '/admin/chronological-registers', 'Organisation & Roster', 40, 'drawer', 'admin', 'manage_chronological_registers', 40],
            ['admin_label_Books', '/admin/books', 'Site Builder', 50, 'drawer', 'admin', 'manage_books', 10],
            ['admin_label_TableOfContents', '/admin/table-of-contents', 'Site Builder', 50, 'drawer', 'admin', 'manage_table_of_contents', 20],
            ['admin_label_Metadata', '/admin/metadata', 'Site Builder', 50, 'drawer', 'admin', 'manage_metadata', 30],
            ['admin_label_ThematicBindings', '/admin/thematic-bindings', 'Site Builder', 50, 'drawer', 'admin', 'manage_thematic_bindings', 40],
            ['admin_label_LexiconCodex', '/admin/lexicon-codex', 'Site Builder', 50, 'drawer', 'admin', 'manage_lexicon_codex', 50],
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
}
