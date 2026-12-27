<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Configuration;
use App\Models\ContentTier;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\LexiconCodex;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pure Blank Core v1 baseline database seeder.
 *
 * Seeds strictly genre-agnostic Blank Core foundations (14 Core Spatie permissions,
 * default Thematic Binding, Core Configurations, 7-slot baseline Grid, Core Books,
 * L-S-V Content Tiers, Table of Contents parameters & links, base en-GB Lexicon tokens,
 * and a local Webmaster account) with zero Track 2 Package lore, rosters, or tables.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 1. Canonical Pure Blank Core v1 Spatie Permissions (14) & Roles
        $corePermissions = [
            'access_admin',
            'view_audit_logs',
            'manage_content_reports',
            'manage_users',
            'manage_access_clearance_roles',
            'manage_configurations',
            'manage_assets',
            'manage_books',
            'manage_table_of_contents',
            'manage_thematic_bindings',
            'manage_lexicon_codex',
            'bypass_content_shield',
            'manage_feature_packs',
            'manage_backups',
        ];

        foreach ($corePermissions as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $webmasterRole = Role::firstOrCreate(['name' => 'webmaster', 'guard_name' => 'web']);
        $seniorUserRole = Role::firstOrCreate(['name' => 'senior user', 'guard_name' => 'web']);
        $userRole = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'guest', 'guard_name' => 'web']);

        $webmasterRole->syncPermissions($corePermissions);
        $seniorUserRole->syncPermissions($corePermissions);
        $userRole->syncPermissions([
            'bypass_content_shield',
        ]);

        // 2. Local Webmaster Account (schema-accurate columns + normalised user_attributes)
        $admin = User::updateOrCreate(
            ['email' => 'admin@mows.engine'],
            [
                'name' => 'System Administrator',
                'password' => Hash::make('admin1234'),
                'email_verified_at' => now(),
            ]
        );
        $admin->syncRoles([$webmasterRole]);

        // Seed protected DB-only break-glass key directly (setAttr() intentionally blocks protected keys)
        $admin->attributes()->updateOrCreate(
            ['attribute_key' => 'emergency_webmaster_bypass'],
            ['attribute_value' => '0']
        );

        $consentTimestamp = now()->toIso8601String();
        $admin->setAttr('age_confirmed_at', $consentTimestamp);
        $admin->setAttr('terms_accepted_at', $consentTimestamp);
        $admin->setAttr('minimum_joining_age_accepted', '18');

        // 3. Default Blank Core Skin Package
        ThematicBinding::updateOrCreate(
            ['directory_name' => 'default'],
            [
                'binding_title' => 'Default',
                'package_version' => '1.0',
                'is_active' => true,
                'is_global_default' => true,
            ]
        );

        // 4. Core Blank Core Configurations (Genre-Agnostic & AI Dormant by Default)
        $configurations = [
            'site_title' => 'MOWS Engine',
            'welcome_title' => 'Welcome to MOWS',
            'welcome_message' => 'A modular collaborative writing community.',
            'ai_mode' => 'off',
            'minimum_joining_age' => '13',
            'content_shield_bypass' => 'locked',
            'theme_governance' => 'user_choice',
            'discord_password_recovery_enabled' => '0',
            'discord_recovery_staff_mention' => '@Staff',
            'rating_language_max' => '2',
            'rating_sex_max' => '1',
            'rating_violence_max' => '2',
            'ai_policy_rating' => '0-0-0',
        ];

        foreach ($configurations as $token => $payload) {
            Configuration::updateOrCreate(
                ['configuration_token' => $token],
                ['configuration_payload' => $payload]
            );
        }

        // 5. Baseline 7-Slot Grid & Pure Blank Core System Books
        $grid = Grid::firstOrCreate(
            ['grid_title' => 'Default Blank Core Grid'],
            ['grid_synopsis' => 'Baseline 7-slot 12-column hybrid grid for Pure Blank Core Books.']
        );

        $sevenSlots = [
            'header',
            'nav',
            'page_header',
            'page_action',
            'content',
            'footer',
            'code',
        ];

        foreach ($sevenSlots as $sortOrder => $slotTitle) {
            GridModule::firstOrCreate(
                [
                    'grid_id' => $grid->id,
                    'grid_module_title' => $slotTitle,
                ],
                [
                    'column_span' => 12,
                    'row_span' => 1,
                    'grid_module_sort_order' => $sortOrder,
                ]
            );
        }

        $systemBooks = [
            '/' => 'Landing',
            '/search' => 'Global Search',
            '/terms' => 'Terms of Service',
            '/privacy' => 'Privacy Policy',
            '/credits' => 'Media & Attribution Credits',
            '/dashboard' => 'Member Dashboard',
            '/admin/command-centre' => 'Command Centre',
            '/admin/configurations' => 'Global Configurations',
            '/admin/books' => 'Books & Grids',
            '/admin/books-grid-builder' => 'Books Grid Builder',
            '/admin/table-of-contents' => 'Table of Contents',
            '/admin/table-of-contents/options' => 'Table of Contents Parameters',
            '/admin/thematic-bindings' => 'Thematic Bindings',
            '/admin/lexicon-codex' => 'Lexicon Codex',
            '/admin/assets' => 'Media & Asset Library',
            '/admin/users' => 'User Management',
            '/admin/access-clearance-roles' => 'Access Clearance Roles',
            '/admin/audit-logs' => 'Administrative Audit Trail',
            '/admin/error-logs' => 'Error Log Viewer',
            '/admin/content-reports' => 'Content Reports',
            '/admin/feature-packs' => 'Feature Packs & Add-Ons',
            '/admin/backups' => 'Backup & Restore Hub',
        ];

        foreach ($systemBooks as $bookUrl => $bookTitle) {
            $book = Book::updateOrCreate(
                ['book_url' => $bookUrl],
                [
                    'book_title' => $bookTitle,
                    'is_published' => true,
                    'grid_id' => $grid->id,
                    'pack_slug' => null,
                ]
            );

            $book->setAttrs(array_merge(
                Book::defaultLayoutAttributesForUrl($bookUrl),
                ['access_clearance' => 'public']
            ));
        }

        // 6. Baseline L-S-V Content Tiers (0-3)
        $contentTiers = [
            ['Language', '0', '0 - None / All Ages', 10, 0],
            ['Language', '1', '1 - Mild Language', 10, 1],
            ['Language', '2', '2 - Moderate Profanity', 10, 2],
            ['Language', '3', '3 - Strong / Explicit Language', 10, 3],
            ['Sex', '0', '0 - None / All Ages', 20, 0],
            ['Sex', '1', '1 - Mild Romance / Innuendo', 20, 1],
            ['Sex', '2', '2 - Suggestive / Fade to Black', 20, 2],
            ['Sex', '3', '3 - Explicit Mature Content (18+)', 20, 3],
            ['Violence', '0', '0 - None / All Ages', 30, 0],
            ['Violence', '1', '1 - Mild Action / Conflict', 30, 1],
            ['Violence', '2', '2 - Moderate Combat / Peril', 30, 2],
            ['Violence', '3', '3 - Graphic Violence / Gore (18+)', 30, 3],
        ];

        foreach ($contentTiers as [$category, $level, $title, $categoryOrder, $tierOrder]) {
            ContentTier::updateOrCreate(
                [
                    'tier_category' => $category,
                    'tier_level' => $level,
                ],
                [
                    'tier_title' => $title,
                    'category_sort_order' => $categoryOrder,
                    'tier_sort_order' => $tierOrder,
                ]
            );
        }

        // 7. Table of Contents Parameters (Locations, Clearances, and Modular Groups spaced by 10s)
        $tocParameters = [
            ['display_location', 'primary', 'label_TableOfContents_Primary', 10],
            ['display_location', 'drawer', 'label_TableOfContents_Drawer', 20],
            ['access_clearance', 'public', 'label_vis_public', 10],
            ['access_clearance', 'guest', 'label_vis_guest', 20],
            ['access_clearance', 'auth', 'label_vis_auth', 30],
            ['access_clearance', 'admin', 'label_vis_admin', 40],
            ['access_clearance', 'super_admin', 'label_Clearance_SuperAdmin', 50],
            ['group', 'Public', 'label_TableOfContents_GroupPublic', 0],
            ['group', 'Member Desk', 'label_TableOfContents_GroupMember', 10],
            ['group', 'Command & Governance', 'label_TableOfContents_GroupCommand', 20],
            ['group', 'Publications & Lore', 'label_TableOfContents_GroupPublicationsLore', 30],
            ['group', 'Organisation & Roster', 'label_TableOfContents_GroupOrganisation', 40],
            ['group', 'Site Builder', 'label_TableOfContents_GroupSiteBuilder', 50],
            ['group', 'System & Bridges', 'label_TableOfContents_GroupSystemBridges', 60],
            ['group', 'Help & Reference', 'label_TableOfContents_GroupHelp', 70],
        ];

        foreach ($tocParameters as [$mode, $value, $title, $sortOrder]) {
            TableOfContentParameter::updateOrCreate(
                [
                    'parameter_mode' => $mode,
                    'parameter_value' => $value,
                ],
                [
                    'parameter_title' => $title,
                    'parameter_sort_order' => $sortOrder,
                ]
            );
        }

        // 8. Pure Blank Core Table of Contents Entries (zero NULL admin permissions)
        $tocEntries = [
            // Primary Bar
            ['public_label_Landing', '/', 'Public', 0, 'primary', 'public', null, 10],
            ['public_label_Search', '/search', 'Public', 0, 'primary', 'public', null, 80],

            // Drawer: Member Desk
            ['public_label_Dashboard', '/dashboard', 'Member Desk', 10, 'drawer', 'auth', null, 10],

            // Drawer: Command & Governance
            ['admin_label_CommandCentre', '/admin/command-centre', 'Command & Governance', 20, 'drawer', 'admin', 'access_admin', 10],
            ['admin_label_Users', '/admin/users', 'Command & Governance', 20, 'drawer', 'admin', 'manage_users', 30],
            ['admin_label_AccessClearanceRoles', '/admin/access-clearance-roles', 'Command & Governance', 20, 'drawer', 'admin', 'manage_access_clearance_roles', 40],
            ['admin_label_ContentReports', '/admin/content-reports', 'Command & Governance', 20, 'drawer', 'admin', 'manage_content_reports', 50],
            ['admin_label_AuditLogs', '/admin/audit-logs', 'Command & Governance', 20, 'drawer', 'admin', 'view_audit_logs', 60],
            ['admin_label_ErrorLogs', '/admin/error-logs', 'Command & Governance', 20, 'drawer', 'admin', 'view_audit_logs', 70],

            // Drawer: Publications & Lore (Core Assets only)
            ['admin_label_Assets', '/admin/assets', 'Publications & Lore', 30, 'drawer', 'admin', 'manage_assets', 80],

            // Drawer: Site Builder
            ['admin_label_Books', '/admin/books', 'Site Builder', 50, 'drawer', 'admin', 'manage_books', 10],
            ['admin_label_TableOfContents', '/admin/table-of-contents', 'Site Builder', 50, 'drawer', 'admin', 'manage_table_of_contents', 20],
            ['admin_label_ThematicBindings', '/admin/thematic-bindings', 'Site Builder', 50, 'drawer', 'admin', 'manage_thematic_bindings', 40],
            ['admin_label_LexiconCodex', '/admin/lexicon-codex', 'Site Builder', 50, 'drawer', 'admin', 'manage_lexicon_codex', 50],

            // Drawer: System & Bridges
            ['admin_label_Configurations', '/admin/configurations', 'System & Bridges', 60, 'drawer', 'admin', 'manage_configurations', 10],
            ['admin_label_FeaturePacks', '/admin/feature-packs', 'System & Bridges', 60, 'drawer', 'admin', 'manage_feature_packs', 20],
            ['admin_label_Backups', '/admin/backups', 'System & Bridges', 60, 'drawer', 'super_admin', 'manage_backups', 30],
        ];

        foreach ($tocEntries as [$key, $url, $group, $groupOrder, $location, $clearance, $permission, $entryOrder]) {
            TableOfContent::updateOrCreate(
                [
                    'destination_url' => $url,
                    'display_location' => $location,
                ],
                [
                    'translation_code_key' => $key,
                    'group_title' => $group,
                    'group_sort_order' => $groupOrder,
                    'access_clearance' => $clearance,
                    'required_permission' => $permission,
                    'window_target' => '_self',
                    'entry_sort_order' => $entryOrder,
                    'parent_entry_id' => null,
                    'is_visible' => true,
                    'pack_slug' => null,
                ]
            );
        }

        // 9. Base en-GB Lexicon Codex Core Tokens (zero dialect_vocab_* entries)
        $baseLexicon = [
            ['public_label_Landing', 'public', 'Navigation', 'Landing'],
            ['public_label_Search', 'public', 'Navigation', 'Global Search'],
            ['public_label_Dashboard', 'public', 'Navigation', 'Member Dashboard'],
            ['admin_label_CommandCentre', 'admin', 'Navigation', 'Command Centre'],
            ['admin_label_Users', 'admin', 'Navigation', 'User Management'],
            ['admin_label_AccessClearanceRoles', 'admin', 'Navigation', 'Access Clearance Roles'],
            ['admin_label_ContentReports', 'admin', 'Navigation', 'Content Reports'],
            ['admin_label_AuditLogs', 'admin', 'Navigation', 'Administrative Audit Trail'],
            ['admin_label_ErrorLogs', 'admin', 'Navigation', 'Error Log Viewer'],
            ['admin_label_Assets', 'admin', 'Navigation', 'Media & Asset Library'],
            ['admin_label_Books', 'admin', 'Navigation', 'Books & Grids'],
            ['admin_label_TableOfContents', 'admin', 'Navigation', 'Table of Contents'],
            ['admin_label_ThematicBindings', 'admin', 'Navigation', 'Thematic Bindings'],
            ['admin_label_LexiconCodex', 'admin', 'Navigation', 'Lexicon Codex'],
            ['admin_label_Configurations', 'admin', 'Navigation', 'Global Configurations'],
            ['admin_label_FeaturePacks', 'admin', 'Navigation', 'Feature Packs & Add-Ons'],
            ['admin_label_Backups', 'admin', 'Navigation', 'Backup & Restore Hub'],
            ['label_TableOfContents_GroupPublic', 'label', 'TableOfContents', 'Public'],
            ['label_TableOfContents_GroupMember', 'label', 'TableOfContents', 'Member Desk'],
            ['label_TableOfContents_GroupCommand', 'label', 'TableOfContents', 'Command & Governance'],
            ['label_TableOfContents_GroupPublicationsLore', 'label', 'TableOfContents', 'Publications & Lore'],
            ['label_TableOfContents_GroupOrganisation', 'label', 'TableOfContents', 'Organisation & Roster'],
            ['label_TableOfContents_GroupSiteBuilder', 'label', 'TableOfContents', 'Site Builder'],
            ['label_TableOfContents_GroupSystemBridges', 'label', 'TableOfContents', 'System & Bridges'],
            ['label_TableOfContents_GroupHelp', 'label', 'TableOfContents', 'Help & Reference'],
        ];

        foreach ($baseLexicon as [$token, $prefixGroup, $groupTitle, $defaultString]) {
            LexiconCodex::updateOrCreate(
                ['semantic_token' => $token],
                [
                    'prefix_group_title' => $prefixGroup,
                    'group_title' => $groupTitle,
                    'default_lexicon_string' => $defaultString,
                    'translation_payloads' => ['gb' => $defaultString],
                ]
            );
        }

        Cache::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
