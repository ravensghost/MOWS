<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // 1. Seed new Layer 6 Spatie permissions and grant them to webmaster
        $newPermissions = [
            'manage_assets',
            'manage_lineage_catalogues',
        ];

        $webmasterRole = Role::where('name', 'webmaster')->where('guard_name', 'web')->first();

        foreach ($newPermissions as $permName) {
            $permission = Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'web',
            ]);

            if ($webmasterRole) {
                $webmasterRole->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 2. Replace legacy 'group' rows in table_of_content_parameters with the canonical 8 groups
        DB::table('table_of_content_parameters')
            ->where('parameter_mode', 'group')
            ->delete();

        $canonicalGroups = [
            ['parameter_value' => 'Public', 'parameter_label' => 'label_TableOfContents_GroupPublic', 'parameter_sort_order' => 0],
            ['parameter_value' => 'Member Desk', 'parameter_label' => 'label_TableOfContents_GroupMember', 'parameter_sort_order' => 10],
            ['parameter_value' => 'Command & Governance', 'parameter_label' => 'label_TableOfContents_GroupCommand', 'parameter_sort_order' => 20],
            ['parameter_value' => 'Publications & Lore', 'parameter_label' => 'label_TableOfContents_GroupPublicationsLore', 'parameter_sort_order' => 30],
            ['parameter_value' => 'Organisation & Roster', 'parameter_label' => 'label_TableOfContents_GroupOrganisation', 'parameter_sort_order' => 40],
            ['parameter_value' => 'Site Builder', 'parameter_label' => 'label_TableOfContents_GroupSiteBuilder', 'parameter_sort_order' => 50],
            ['parameter_value' => 'System & Bridges', 'parameter_label' => 'label_TableOfContents_GroupSystemBridges', 'parameter_sort_order' => 60],
            ['parameter_value' => 'Help & Reference', 'parameter_label' => 'label_TableOfContents_GroupHelp', 'parameter_sort_order' => 70],
        ];

        foreach ($canonicalGroups as $group) {
            DB::table('table_of_content_parameters')->insert([
                'parameter_mode' => 'group',
                'parameter_value' => $group['parameter_value'],
                'parameter_label' => $group['parameter_label'],
                'parameter_sort_order' => $group['parameter_sort_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 3. Remove navbar-rendered holdovers from table_of_contents (they remain in books)
        DB::table('table_of_contents')
            ->whereIn('destination_url', ['/folios/create', '/correspondence'])
            ->delete();

        // 4. Upsert Primary Navigation Bar entries (Group 0: Public)
        $primaryEntries = [
            ['destination_url' => '/', 'translation_code_key' => 'public_label_Landing', 'entry_sort_order' => 10, 'parent_url' => null],
            ['destination_url' => '/roster', 'translation_code_key' => 'public_label_Roster', 'entry_sort_order' => 30, 'parent_url' => null],
            ['destination_url' => '/sections-positions', 'translation_code_key' => 'public_label_DivisionSynopses', 'entry_sort_order' => 31, 'parent_url' => '/roster'],
            ['destination_url' => '/apply', 'translation_code_key' => 'public_label_CandidatePetition', 'entry_sort_order' => 32, 'parent_url' => '/roster'],
            ['destination_url' => '/simm', 'translation_code_key' => 'public_label_EncyclopediaCodex', 'entry_sort_order' => 40, 'parent_url' => null],
        ];

        foreach ($primaryEntries as $entry) {
            $parentId = null;
            if ($entry['parent_url']) {
                $parentId = DB::table('table_of_contents')
                    ->where('destination_url', $entry['parent_url'])
                    ->value('id');
            }

            DB::table('table_of_contents')->updateOrInsert(
                ['destination_url' => $entry['destination_url']],
                [
                    'translation_code_key' => $entry['translation_code_key'],
                    'group_title' => 'Public',
                    'group_sort_order' => 0,
                    'display_location' => 'primary',
                    'access_clearance' => 'public',
                    'required_permission' => null,
                    'window_target' => '_self',
                    'entry_sort_order' => $entry['entry_sort_order'],
                    'parent_entry_id' => $parentId,
                    'is_visible' => true,
                    'updated_at' => $now,
                ]
            );
        }

        // 5. Upsert Context Drawer entries (Groups 10–60) & backfill all legacy NULL permissions
        $drawerEntries = [
            // Group 10: Member Desk
            ['url' => '/dashboard', 'key' => 'public_label_Dashboard', 'group' => 'Member Desk', 'g_order' => 10, 'e_order' => 10, 'clearance' => 'auth', 'perm' => null],

            // Group 20: Command & Governance
            ['url' => '/admin/command-centre', 'key' => 'admin_label_CommandCentre', 'group' => 'Command & Governance', 'g_order' => 20, 'e_order' => 10, 'clearance' => 'admin', 'perm' => 'access_admin'],
            ['url' => '/admin/candidate-petitions', 'key' => 'admin_label_CandidatePetitions', 'group' => 'Command & Governance', 'g_order' => 20, 'e_order' => 20, 'clearance' => 'admin', 'perm' => 'petitions_view'],
            ['url' => '/admin/users', 'key' => 'admin_label_Users', 'group' => 'Command & Governance', 'g_order' => 20, 'e_order' => 30, 'clearance' => 'admin', 'perm' => 'manage_users'],
            ['url' => '/admin/access-clearance-roles', 'key' => 'admin_label_AccessClearanceRoles', 'group' => 'Command & Governance', 'g_order' => 20, 'e_order' => 40, 'clearance' => 'admin', 'perm' => 'manage_access_clearance_roles'],

            // Group 30: Publications & Lore
            ['url' => '/admin/volumes', 'key' => 'admin_label_Publication', 'group' => 'Publications & Lore', 'g_order' => 30, 'e_order' => 10, 'clearance' => 'admin', 'perm' => 'manage_publications'],
            ['url' => '/admin/bulletins', 'key' => 'admin_label_Bulletins', 'group' => 'Publications & Lore', 'g_order' => 30, 'e_order' => 30, 'clearance' => 'admin', 'perm' => 'manage_bulletins'],
            ['url' => '/admin/encyclopedia-codex', 'key' => 'admin_label_EncyclopediaCodex', 'group' => 'Publications & Lore', 'g_order' => 30, 'e_order' => 40, 'clearance' => 'admin', 'perm' => 'manage_encyclopedia_codex'],
            ['url' => '/admin/lineage-catalogues', 'key' => 'admin_label_LineageCatalogues', 'group' => 'Publications & Lore', 'g_order' => 30, 'e_order' => 50, 'clearance' => 'admin', 'perm' => 'manage_lineage_catalogues'],
            ['url' => '/admin/assets', 'key' => 'admin_label_Assets', 'group' => 'Publications & Lore', 'g_order' => 30, 'e_order' => 80, 'clearance' => 'admin', 'perm' => 'manage_assets'],

            // Group 40: Organisation & Roster
            ['url' => '/admin/divisions', 'key' => 'admin_label_Divisions', 'group' => 'Organisation & Roster', 'g_order' => 40, 'e_order' => 10, 'clearance' => 'admin', 'perm' => 'manage_divisions'],
            ['url' => '/admin/insignia', 'key' => 'admin_label_Insignia', 'group' => 'Organisation & Roster', 'g_order' => 40, 'e_order' => 20, 'clearance' => 'admin', 'perm' => 'manage_insignia'],
            ['url' => '/admin/distinctions', 'key' => 'admin_label_Distinctions', 'group' => 'Organisation & Roster', 'g_order' => 40, 'e_order' => 30, 'clearance' => 'admin', 'perm' => 'manage_distinctions'],
            ['url' => '/admin/chronological-registers', 'key' => 'admin_label_ChronologicalRegisters', 'group' => 'Organisation & Roster', 'g_order' => 40, 'e_order' => 40, 'clearance' => 'admin', 'perm' => 'manage_chronological_registers'],

            // Group 50: Site Builder
            ['url' => '/admin/books', 'key' => 'admin_label_Books', 'group' => 'Site Builder', 'g_order' => 50, 'e_order' => 10, 'clearance' => 'admin', 'perm' => 'manage_books'],
            ['url' => '/admin/table-of-contents', 'key' => 'admin_label_TableOfContents', 'group' => 'Site Builder', 'g_order' => 50, 'e_order' => 20, 'clearance' => 'admin', 'perm' => 'manage_table_of_contents'],
            ['url' => '/admin/metadata', 'key' => 'admin_label_Metadata', 'group' => 'Site Builder', 'g_order' => 50, 'e_order' => 30, 'clearance' => 'admin', 'perm' => 'manage_metadata'],
            ['url' => '/admin/thematic-bindings', 'key' => 'admin_label_ThematicBindings', 'group' => 'Site Builder', 'g_order' => 50, 'e_order' => 40, 'clearance' => 'admin', 'perm' => 'manage_thematic_bindings'],
            ['url' => '/admin/lexicon-codex', 'key' => 'admin_label_LexiconCodex', 'group' => 'Site Builder', 'g_order' => 50, 'e_order' => 50, 'clearance' => 'admin', 'perm' => 'manage_lexicon_codex'],

            // Group 60: System & Bridges
            ['url' => '/admin/configurations', 'key' => 'admin_label_Configurations', 'group' => 'System & Bridges', 'g_order' => 60, 'e_order' => 10, 'clearance' => 'admin', 'perm' => 'manage_configurations'],
        ];

        foreach ($drawerEntries as $entry) {
            DB::table('table_of_contents')->updateOrInsert(
                ['destination_url' => $entry['url']],
                [
                    'translation_code_key' => $entry['key'],
                    'group_title' => $entry['group'],
                    'group_sort_order' => $entry['g_order'],
                    'display_location' => 'drawer',
                    'access_clearance' => $entry['clearance'],
                    'required_permission' => $entry['perm'],
                    'window_target' => '_self',
                    'entry_sort_order' => $entry['e_order'],
                    'parent_entry_id' => null,
                    'is_visible' => true,
                    'updated_at' => $now,
                ]
            );
        }

        // 6. Flush cached navigation array
        Cache::forget('table_of_contents_all_array');
    }

    public function down(): void
    {
        Cache::forget('table_of_contents_all_array');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};