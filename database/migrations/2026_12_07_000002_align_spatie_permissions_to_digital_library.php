<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Canonical mapping from legacy permission names to Digital Library nomenclature.
     *
     * @var array<string, string>
     */
    private array $permissionMap = [
        // Candidate Petitions & Council Evaluations
        'applications_view' => 'petitions_view',
        'applications_vote' => 'petitions_evaluate',
        'applications_approve' => 'petitions_approve',
        'manage_applications' => 'manage_petitions',

        // Divisions, Assignments & Personae
        'manage_roster_assignments' => 'manage_persona_assignments',
        'manage_manifest_structure' => 'manage_divisions',
        'manage_sections' => 'manage_divisions',

        // Chronological Registers
        'issue_service_records' => 'issue_chronological_registers',
        'manage_service_records' => 'manage_chronological_registers',
        'publish_service_records' => 'publish_chronological_registers',

        // Distinctions
        'issue_awards' => 'issue_distinctions',
        'manage_awards' => 'manage_distinctions',
        'publish_award' => 'publish_distinctions',

        // Insignia & Bulletins
        'manage_ranks' => 'manage_insignia',
        'publish_news' => 'publish_bulletins',
        'manage_news' => 'manage_bulletins',

        // Shelves, Volumes & Folios
        'manage_story_arcs' => 'manage_publications',
        'manage_story' => 'manage_publications',
        'edit_chapter' => 'edit_folio',
        'publish_chapter' => 'publish_folio',
        'edit_book' => 'edit_volume',
        'publish_book' => 'publish_volume',
        'edit_bookcase' => 'edit_shelf',
        'publish_bookcase' => 'publish_shelf',

        // System & Structure Administration
        'manage_pages' => 'manage_books',
        'manage_forms' => 'manage_metadata',
        'manage_lexicon' => 'manage_lexicon_codex',
        'manage_themes' => 'manage_thematic_bindings',
        'manage_navigation' => 'manage_table_of_contents',
        'manage_settings' => 'manage_configurations',
        'manage_roles' => 'manage_access_clearance_roles',
        'manage_wiki' => 'manage_encyclopedia_codex',
        'access-admin' => 'access_admin',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::transaction(function (): void {
            foreach ($this->permissionMap as $legacyName => $canonicalName) {
                $legacyRow = DB::table('permissions')
                    ->where('name', $legacyName)
                    ->where('guard_name', 'web')
                    ->first();

                if ($legacyRow) {
                    $canonicalRow = DB::table('permissions')
                        ->where('name', $canonicalName)
                        ->where('guard_name', 'web')
                        ->first();

                    if ($canonicalRow && (int) $canonicalRow->id !== (int) $legacyRow->id) {
                        // Merge role links onto the canonical permission ID before removing the duplicate
                        if (Schema::hasTable('role_has_permissions')) {
                            $roleIds = DB::table('role_has_permissions')
                                ->where('permission_id', $legacyRow->id)
                                ->pluck('role_id');

                            foreach ($roleIds as $roleId) {
                                DB::table('role_has_permissions')->insertOrIgnore([
                                    'permission_id' => $canonicalRow->id,
                                    'role_id' => $roleId,
                                ]);
                            }

                            DB::table('role_has_permissions')
                                ->where('permission_id', $legacyRow->id)
                                ->delete();
                        }

                        // Merge direct user/model links if any exist
                        if (Schema::hasTable('model_has_permissions')) {
                            $modelLinks = DB::table('model_has_permissions')
                                ->where('permission_id', $legacyRow->id)
                                ->get();

                            foreach ($modelLinks as $link) {
                                DB::table('model_has_permissions')->insertOrIgnore([
                                    'permission_id' => $canonicalRow->id,
                                    'model_type' => $link->model_type,
                                    'model_id' => $link->model_id,
                                ]);
                            }

                            DB::table('model_has_permissions')
                                ->where('permission_id', $legacyRow->id)
                                ->delete();
                        }

                        DB::table('permissions')->where('id', $legacyRow->id)->delete();
                    } else {
                        // Rename in place to keep all existing role_has_permissions links intact
                        DB::table('permissions')
                            ->where('id', $legacyRow->id)
                            ->update([
                                'name' => $canonicalName,
                                'updated_at' => now(),
                            ]);
                    }
                }

                // Update Table of Contents navigation permission gates
                if (Schema::hasTable('table_of_contents') && Schema::hasColumn('table_of_contents', 'required_permission')) {
                    DB::table('table_of_contents')
                        ->where('required_permission', $legacyName)
                        ->update(['required_permission' => $canonicalName]);
                }

                // Update Book Module clearance gates
                if (Schema::hasTable('book_modules') && Schema::hasColumn('book_modules', 'access_clearance')) {
                    DB::table('book_modules')
                        ->where('access_clearance', $legacyName)
                        ->update(['access_clearance' => $canonicalName]);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('table_of_contents_all_array');
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        // One-to-one reverse mapping (merged pairs revert to their primary legacy name)
        $reverseMap = [
            'petitions_view' => 'applications_view',
            'petitions_evaluate' => 'applications_vote',
            'petitions_approve' => 'applications_approve',
            'manage_petitions' => 'manage_applications',
            'manage_persona_assignments' => 'manage_roster_assignments',
            'manage_divisions' => 'manage_sections',
            'issue_chronological_registers' => 'issue_service_records',
            'manage_chronological_registers' => 'manage_service_records',
            'publish_chronological_registers' => 'publish_service_records',
            'issue_distinctions' => 'issue_awards',
            'manage_distinctions' => 'manage_awards',
            'publish_distinctions' => 'publish_award',
            'manage_insignia' => 'manage_ranks',
            'publish_bulletins' => 'publish_news',
            'manage_bulletins' => 'manage_news',
            'manage_publications' => 'manage_story',
            'edit_folio' => 'edit_chapter',
            'publish_folio' => 'publish_chapter',
            'edit_volume' => 'edit_book',
            'publish_volume' => 'publish_book',
            'edit_shelf' => 'edit_bookcase',
            'publish_shelf' => 'publish_bookcase',
            'manage_books' => 'manage_pages',
            'manage_metadata' => 'manage_forms',
            'manage_lexicon_codex' => 'manage_lexicon',
            'manage_thematic_bindings' => 'manage_themes',
            'manage_table_of_contents' => 'manage_navigation',
            'manage_configurations' => 'manage_settings',
            'manage_access_clearance_roles' => 'manage_roles',
            'manage_encyclopedia_codex' => 'manage_wiki',
            'access_admin' => 'access-admin',
        ];

        DB::transaction(function () use ($reverseMap): void {
            foreach ($reverseMap as $canonicalName => $legacyName) {
                DB::table('permissions')
                    ->where('name', $canonicalName)
                    ->where('guard_name', 'web')
                    ->update([
                        'name' => $legacyName,
                        'updated_at' => now(),
                    ]);

                if (Schema::hasTable('table_of_contents') && Schema::hasColumn('table_of_contents', 'required_permission')) {
                    DB::table('table_of_contents')
                        ->where('required_permission', $canonicalName)
                        ->update(['required_permission' => $legacyName]);
                }

                if (Schema::hasTable('book_modules') && Schema::hasColumn('book_modules', 'access_clearance')) {
                    DB::table('book_modules')
                        ->where('access_clearance', $canonicalName)
                        ->update(['access_clearance' => $legacyName]);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('table_of_contents_all_array');
    }
};