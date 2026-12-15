<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Configuration;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\ThematicBinding;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Blank Core baseline database seeder for MOWS Engine v1.
 *
 * Seeds strictly genre-agnostic system foundations (Spatie roles/permissions,
 * default Thematic Binding, core Configurations, baseline Grid, core Books,
 * and a local Webmaster account) with zero universe-specific lore or rosters.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 1. Canonical Spatie Permissions & Roles
        $permissions = [
            'access_admin',
            'view_audit_logs',
            'manage_content_reports',
            'manage_users',
            'manage_access_clearance_roles',
            'manage_configurations',
            'petitions_view',
            'petitions_evaluate',
            'petitions_approve',
            'manage_petitions',
            'manage_persona_assignments',
            'manage_divisions',
            'manage_insignia',
            'manage_distinctions',
            'manage_chronological_registers',
            'manage_publications',
            'manage_stories',
            'edit_folio',
            'publish_folio',
            'content_shield',
            'manage_bulletins',
            'manage_encyclopedia_codex',
            'manage_lineage_catalogues',
            'manage_assets',
            'manage_books',
            'manage_table_of_contents',
            'manage_metadata',
            'manage_thematic_bindings',
            'manage_lexicon_codex',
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
            'content_shield',
        ]);

        // 2. Local Webmaster Account
        $admin = User::updateOrCreate(
            ['email' => 'admin@mows.engine'],
            [
                'name' => 'System Administrator',
                'password' => Hash::make('admin1234'),
                'role' => 'webmaster',
                'app_status' => 'approved',
                'email_verified_at' => now(),
            ]
        );
        $admin->syncRoles([$webmasterRole]);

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
            'character_limit_enforced' => 'true',
            'approval_review_mode' => 'single',
            'rejection_protocol' => 'soft_lock',
            'content_shield_bypass' => 'locked',
            'theme_governance' => 'user_choice',
            'discord_password_recovery_enabled' => '0',
            'discord_recovery_staff_mention' => '@Staff',
        ];

        foreach ($configurations as $token => $payload) {
            Configuration::updateOrCreate(
                ['configuration_token' => $token],
                ['configuration_payload' => $payload]
            );
        }

        // 5. Baseline 12-Column Grid & System Books
        $grid = Grid::firstOrCreate(
            ['grid_title' => 'Default Blank Core Grid'],
            ['grid_synopsis' => 'Baseline full-width 12-column grid for Blank Core Books.']
        );

        foreach (['Content', 'Top', 'Middle', 'Bottom'] as $sortOrder => $title) {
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

        $systemBooks = [
            '/' => 'Landing',
            '/dashboard' => 'Member Dashboard',
            '/admin/command-centre' => 'Command Centre',
            '/admin/configurations' => 'Global Configurations',
            '/admin/books' => 'Books & Grids',
            '/admin/table-of-contents' => 'Table of Contents',
            '/admin/thematic-bindings' => 'Thematic Bindings',
            '/admin/lexicon-codex' => 'Lexicon Codex',
            '/admin/users' => 'User Management',
            '/admin/access-clearance-roles' => 'Access Clearance Roles',
            '/admin/audit-logs' => 'Administrative Audit Trail',
            '/admin/content-reports' => 'Content Reports',
        ];

        foreach ($systemBooks as $bookUrl => $bookTitle) {
            Book::firstOrCreate(
                ['book_url' => $bookUrl],
                [
                    'book_title' => $bookTitle,
                    'is_published' => true,
                    'grid_id' => $grid->id,
                ]
            );
        }

        Cache::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}