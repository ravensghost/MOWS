<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SECTION_MARKER = '<!-- statutory-compliance-notice -->';

    public function up(): void
    {
        if (! Schema::hasTable('books') || ! Schema::hasTable('book_modules') || ! Schema::hasTable('modules')) {
            return;
        }

        $complianceHtml = self::SECTION_MARKER
            . '<h3>Age Eligibility &amp; International Statutory Compliance</h3>'
            . '<p>Participation on this community requires meeting the configured Minimum Joining Age (with a platform-wide 13+ hard floor, and 16+ or 18+ thresholds where configured for mature themes). '
            . 'These age-gating and content-governance safeguards are designed to support international online safety, child privacy, and age-assurance frameworks — including the <strong>UK Online Safety Act &amp; UK GDPR</strong>, '
            . '<strong>US federal (COPPA) and applicable state-level age-verification laws</strong>, the <strong>EU Digital Services Act (DSA) &amp; GDPR</strong>, '
            . '<strong>Australia\'s Online Safety Act</strong>, and other applicable regional regulations.</p>'
            . '<p>Ineligible applicants are rejected prior to account or petition creation with zero personal data retention. '
            . '<em>Disclaimer:</em> This platform provides zero-retention age gating and content-tier controls as a technical baseline; site Webmasters and community operators remain solely responsible for verifying whether their jurisdiction or content profile requires additional age-verification or statutory compliance measures.</p>';

        $termsBook = DB::table('books')->where('book_url', '/terms')->first();

        if (! $termsBook) {
            $gridId = DB::table('grids')->where('grid_title', 'Full Width')->value('id')
                ?? DB::table('grids')->orderBy('id')->value('id');
            $docModuleId = DB::table('modules')->where('module_token', 'document')->value('id');

            if (! $gridId || ! $docModuleId) {
                return;
            }

            $slotId = DB::table('grid_modules')
                ->where('grid_id', $gridId)
                ->orderBy('grid_module_sort_order')
                ->value('id');

            if (! $slotId) {
                return;
            }

            $bookId = DB::table('books')->insertGetId([
                'book_title' => 'Terms of Service',
                'book_url' => '/terms',
                'grid_id' => $gridId,
                'is_published' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('book_modules')->insert([
                'book_id' => $bookId,
                'module_id' => $docModuleId,
                'grid_module_id' => $slotId,
                'module_sort_order' => 0,
                'book_config' => json_encode([
                    'title' => 'Terms of Service',
                    'content' => $complianceHtml,
                ]),
                'access_clearance' => null,
                'is_visible' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $docModuleId = DB::table('modules')->where('module_token', 'document')->value('id');
        if (! $docModuleId) {
            return;
        }

        $existingBlock = DB::table('book_modules')
            ->where('book_id', $termsBook->id)
            ->where('module_id', $docModuleId)
            ->orderBy('module_sort_order')
            ->first();

        if (! $existingBlock) {
            return;
        }

        $config = json_decode((string) $existingBlock->book_config, true);
        if (! is_array($config)) {
            $config = [];
        }

        $currentContent = (string) ($config['content'] ?? '');
        if (str_contains($currentContent, self::SECTION_MARKER)) {
            $updatedContent = preg_replace(
                '/' . preg_quote(self::SECTION_MARKER, '/') . '.*$/s',
                $complianceHtml,
                $currentContent
            ) ?? ($currentContent . $complianceHtml);
        } else {
            $updatedContent = trim($currentContent) !== ''
                ? $currentContent . "\n" . $complianceHtml
                : $complianceHtml;
        }

        $config['content'] = $updatedContent;

        DB::table('book_modules')
            ->where('id', $existingBlock->id)
            ->update([
                'book_config' => json_encode($config),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Non-destructive: retain community Terms of Service text on rollback
    }
};