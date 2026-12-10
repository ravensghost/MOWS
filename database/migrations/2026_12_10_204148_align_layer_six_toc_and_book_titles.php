<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Canonical mapping for legacy table_of_contents.translation_code_key values.
     *
     * @var array<string, string>
     */
    private array $tocKeyMap = [
        'admin_label_settings' => 'admin_label_Configurations',
        'admin_label_lexicon' => 'admin_label_LexiconCodex',
        'admin_label_theme' => 'admin_label_ThematicBindings',
        'admin_label_PageBuilder' => 'admin_label_Books',
        'admin_label_FormsHub' => 'admin_label_Metadata',
        'admin_label_news' => 'admin_label_Bulletins',
        'admin_label_navigation' => 'admin_label_TableOfContents',
        'admin_label_applications' => 'admin_label_CandidatePetitions',
        'admin_label_SectionsPositions' => 'admin_label_Divisions',
        'admin_label_AdminDashboard' => 'admin_label_CommandCentre',
        'admin_label_ranks' => 'admin_label_Insignia',
        'admin_label_story' => 'admin_label_Publication',
        'admin_label_roles' => 'admin_label_AccessClearanceRoles',
        'admin_label_awards' => 'admin_label_Distinctions',
        'admin_label_Awards' => 'admin_label_Distinctions',
        'admin_label_ServiceRecords' => 'admin_label_ChronologicalRegisters',
        'admin_label_WikiManager' => 'admin_label_EncyclopediaCodex',
        'public_label_S&PDes' => 'public_label_DivisionSynopses',
    ];

    /**
     * Canonical mapping for legacy table_of_content_parameters.parameter_label values.
     *
     * @var array<string, string>
     */
    private array $parameterLabelMap = [
        'label_vis_SAdmin' => 'label_Clearance_SuperAdmin',
        'label_nav_location' => 'label_TableOfContents_Location',
        'label_nav_primary' => 'label_TableOfContents_Primary',
        'label_nav_drawer' => 'label_TableOfContents_Drawer',
        'label_nav_group' => 'label_TableOfContents_Group',
    ];

    /**
     * Canonical Digital Library titles for legacy books rows, keyed by canonical book_url.
     *
     * @var array<string, string>
     */
    private array $canonicalBookTitles = [
        '/admin/command-centre' => 'Command Centre',
        '/admin/configurations' => 'Global Configurations',
        '/admin/lexicon-codex' => 'Lexicon Codex',
        '/admin/thematic-bindings' => 'Thematic Bindings',
        '/admin/books' => 'Books & Grids',
        '/admin/metadata' => 'Metadata & Forms Hub',
        '/admin/bulletins' => 'Bulletins',
        '/admin/table-of-contents' => 'Table of Contents',
        '/admin/candidate-petitions' => 'Candidate Petitions',
        '/admin/divisions' => 'Divisions & Assignments',
        '/admin/insignia' => 'Insignia Manager',
        '/admin/volumes' => 'Publications Manager',
        '/admin/access-clearance-roles' => 'Access Clearance Roles',
        '/admin/distinctions' => 'Distinctions Manager',
        '/admin/chronological-registers' => 'Chronological Registers',
        '/admin/encyclopedia-codex' => 'Encyclopedia Codex',
        '/folios/create' => 'Write Folio',
        '/correspondence' => 'Correspondence',
    ];

    public function up(): void
    {
        // 1. Standardise legacy translation_code_key values in table_of_contents
        foreach ($this->tocKeyMap as $legacyKey => $canonicalKey) {
            DB::table('table_of_contents')
                ->where('translation_code_key', $legacyKey)
                ->update(['translation_code_key' => $canonicalKey]);
        }

        // 2. Standardise legacy parameter_label values in table_of_content_parameters
        foreach ($this->parameterLabelMap as $legacyLabel => $canonicalLabel) {
            DB::table('table_of_content_parameters')
                ->where('parameter_label', $legacyLabel)
                ->update(['parameter_label' => $canonicalLabel]);
        }

        // Catch any remaining label_nav_* parameter labels dynamically
        $remainingNavParams = DB::table('table_of_content_parameters')
            ->where('parameter_label', 'like', 'label_nav_%')
            ->get(['id', 'parameter_label']);

        foreach ($remainingNavParams as $param) {
            $updatedLabel = 'label_TableOfContents_' . substr((string) $param->parameter_label, strlen('label_nav_'));

            DB::table('table_of_content_parameters')
                ->where('id', $param->id)
                ->update(['parameter_label' => $updatedLabel]);
        }

        // 3. Fix "Command Center" -> "Command Centre" and align legacy admin book titles
        DB::table('books')
            ->where('book_title', 'Command Center')
            ->update(['book_title' => 'Command Centre']);

        foreach ($this->canonicalBookTitles as $bookUrl => $canonicalTitle) {
            DB::table('books')
                ->where('book_url', $bookUrl)
                ->update(['book_title' => $canonicalTitle]);
        }

        Cache::forget('table_of_contents_all_array');
    }

    public function down(): void
    {
        foreach ($this->tocKeyMap as $legacyKey => $canonicalKey) {
            if ($legacyKey === 'admin_label_Awards') {
                continue;
            }

            DB::table('table_of_contents')
                ->where('translation_code_key', $canonicalKey)
                ->update(['translation_code_key' => $legacyKey]);
        }

        foreach ($this->parameterLabelMap as $legacyLabel => $canonicalLabel) {
            DB::table('table_of_content_parameters')
                ->where('parameter_label', $canonicalLabel)
                ->update(['parameter_label' => $legacyLabel]);
        }

        Cache::forget('table_of_contents_all_array');
    }
};