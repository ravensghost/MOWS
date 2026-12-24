<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Book;
use App\Models\Configuration;
use App\Models\ContentTier;
use App\Models\Grid;
use App\Models\LexiconCodex;
use App\Models\MediaCredit;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Isolated unit tests verifying Pure Blank Core v1 schema hardening
 * (canonical *_title columns, nullable indexed pack_slug columns, canonical
 * media_credit ledger, and UNIQUE user_attributes composite key) alongside
 * DatabaseSeeder baseline alignment.
 */
class CoreSchemaAndSeederTest extends TestCase
{
    use DatabaseTransactions;

    protected bool $seedMowsEnvironment = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function core_schema_has_canonical_title_pack_slug_and_media_credit_tables(): void
    {
        $this->assertTrue(Schema::hasColumn('table_of_content_parameters', 'parameter_title'));
        $this->assertFalse(Schema::hasColumn('table_of_content_parameters', 'parameter_label'));

        $this->assertTrue(Schema::hasColumn('content_tiers', 'tier_title'));
        $this->assertFalse(Schema::hasColumn('content_tiers', 'tier_label'));

        $this->assertTrue(Schema::hasColumn('books', 'pack_slug'));
        $this->assertTrue(Schema::hasColumn('table_of_contents', 'pack_slug'));

        $this->assertTrue(Schema::hasTable('media_credit'));
        $this->assertTrue(Schema::hasColumns('media_credit', [
            'media_uri',
            'uploaded_by_user_id',
            'persona_id',
            'persona_name',
            'face',
            'body',
            'background',
            'art_style',
            'source_url',
            'credit_notes',
            'credit_status',
            'is_private',
        ]));
    }

    #[Test]
    public function user_attributes_enforces_unique_user_id_and_attribute_key_constraint(): void
    {
        $user = User::factory()->create();

        DB::table('user_attributes')->insert([
            'user_id' => $user->id,
            'attribute_key' => 'timezone',
            'attribute_value' => 'Europe/London',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('user_attributes')->insert([
            'user_id' => $user->id,
            'attribute_key' => 'timezone',
            'attribute_value' => 'UTC',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function media_credit_model_casts_attributes_and_flushes_cache_on_mutation(): void
    {
        $user = User::factory()->create();

        Cache::forever(MediaCredit::CACHE_KEY, ['stale' => true]);

        $credit = MediaCredit::create([
            'media_uri' => '/images/uploads/test-portrait.webp',
            'uploaded_by_user_id' => $user->id,
            'persona_name' => 'Commander Vance',
            'face' => 'Public Domain Reference',
            'credit_status' => MediaCredit::STATUS_USER_PROVIDED,
            'is_private' => true,
        ]);

        $this->assertTrue($credit->is_private);
        $this->assertSame($user->id, $credit->uploaded_by_user_id);
        $this->assertFalse(Cache::has(MediaCredit::CACHE_KEY));
    }

    #[Test]
    public function database_seeder_provisions_pure_blank_core_v1_baseline(): void
    {
        $this->seed(DatabaseSeeder::class);

        // 1. Core permissions (including bypass_content_shield, manage_feature_packs, manage_backups)
        foreach ([
            'access_admin',
            'bypass_content_shield',
            'manage_feature_packs',
            'manage_backups',
            'manage_assets',
            'view_audit_logs',
            'manage_content_reports',
        ] as $permission) {
            $this->assertTrue(
                Permission::where('name', $permission)->where('guard_name', 'web')->exists(),
                "Expected Core permission '{$permission}' to be seeded."
            );
        }

        $userRole = Role::where('name', 'user')->where('guard_name', 'web')->firstOrFail();
        $this->assertTrue($userRole->hasPermissionTo('bypass_content_shield'));
        $this->assertFalse($userRole->hasPermissionTo('edit_folio'));

        // 2. Webmaster user_attributes baseline
        $webmaster = User::where('email', 'admin@mows.engine')->firstOrFail();
        $this->assertTrue($webmaster->hasRole('webmaster'));
        $this->assertSame('0', $webmaster->getAttr('emergency_webmaster_bypass'));
        $this->assertNotNull($webmaster->getAttr('age_confirmed_at'));
        $this->assertNotNull($webmaster->getAttr('terms_accepted_at'));

        // 3. Site-level L-S-V / R-S-V defaults
        $this->assertSame('0-0-0', Configuration::where('configuration_token', 'ai_policy_rating')->value('configuration_payload'));
        $this->assertSame('2', Configuration::where('configuration_token', 'rating_language_max')->value('configuration_payload'));

        // 4. 7-Slot Baseline Grid & Core Books (pack_slug = NULL)
        $grid = Grid::where('grid_title', 'Default Blank Core Grid')->with('gridModules')->firstOrFail();
        $slotTitles = $grid->gridModules->pluck('grid_module_title')->all();
        foreach (['header', 'nav', 'page_header', 'page_action', 'content', 'footer', 'code'] as $slot) {
            $this->assertContains($slot, $slotTitles);
        }

        $featurePacksBook = Book::where('book_url', '/admin/feature-packs')->firstOrFail();
        $this->assertNull($featurePacksBook->pack_slug);
        $this->assertTrue($featurePacksBook->is_published);

        // 5. Content Tiers & ToC Parameters using canonical *_title columns
        $this->assertTrue(ContentTier::where('tier_category', 'Language')->where('tier_level', '0')->whereNotNull('tier_title')->exists());
        $this->assertTrue(TableOfContentParameter::where('parameter_mode', 'group')->where('parameter_value', 'Site Builder')->where('parameter_title', 'label_TableOfContents_GroupSiteBuilder')->exists());

        // 6. Blank Core Admin ToC entries have explicit non-NULL required_permission and pack_slug = NULL
        $adminTocWithoutPermission = TableOfContent::where('destination_url', 'like', '/admin/%')
            ->whereNull('pack_slug')
            ->whereNull('required_permission')
            ->count();
        $this->assertSame(0, $adminTocWithoutPermission);

        // 7. Base en-GB Lexicon tokens seeded
        $this->assertTrue(LexiconCodex::where('semantic_token', 'admin_label_FeaturePacks')->exists());
    }
}
