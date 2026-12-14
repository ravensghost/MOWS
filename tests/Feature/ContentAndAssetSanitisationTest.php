<?php

namespace Tests\Feature;

use App\Models\Folio;
use App\Models\Persona;
use App\Models\PublicationState;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

/**
 * Consolidated feature tests for Folio HTML sanitisation, SVG asset upload sanitisation,
 * ThematicBinding ZIP SVG stripping, and malformed payload rejection.
 */
class ContentAndAssetSanitisationTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    private array $cleanupPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanupPaths as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
            } elseif (is_file($path)) {
                File::delete($path);
            }
        }

        parent::tearDown();
    }

    /**
     * Create a standard Shelf, PublicationState, and Volume fixture for Folio authoring tests.
     */
    private function createTestVolume(): Volume
    {
        $shelf = Shelf::create([
            'shelf_title' => 'Test Shelf',
            'shelf_sort_order' => 1,
        ]);

        $publicationState = PublicationState::firstOrCreate(
            ['state_token' => 'active'],
            [
                'state_title' => 'Active',
                'state_sort_order' => 1,
            ]
        );

        return Volume::create([
            'shelf_id' => $shelf->id,
            'publication_state_id' => $publicationState->id,
            'volume_title' => 'Test Volume',
            'volume_sort_order' => 1,
        ]);
    }

    /**
     * Build a temporary ZIP archive for Skin upload testing.
     *
     * @param  array<string, string>  $entries
     */
    private function createTemporaryZip(array $entries): string
    {
        $zipPath = storage_path('framework/testing_' . uniqid('skin_', true) . '.zip');
        $this->cleanupPaths[] = $zipPath;

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        foreach ($entries as $relativePath => $content) {
            $zip->addFromString($relativePath, $content);
        }

        $zip->close();

        return $zipPath;
    }

    // =========================================================================
    // FOLIO HTML SANITISATION
    // =========================================================================

    #[Test]
    public function folio_content_is_sanitised_before_it_is_saved(): void
    {
        $user = User::factory()->member()->create();
        $persona = Persona::create([
            'user_id' => $user->id,
            'persona_name' => 'Writer Persona',
            'persona_status' => 'active',
        ]);
        $volume = $this->createTestVolume();

        $maliciousContent = "<script>alert('xss_attack');</script><p>Safe story paragraph text.</p>";

        $response = $this->actingAs($user)->postJson('/folios', [
            'volume_id' => $volume->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'ic_day' => 1,
            'ic_time' => '0800',
            'scene_location' => 'Bridge Hub',
            'content_tier_l' => 1,
            'content_tier_s' => 1,
            'content_tier_v' => 1,
            'folio_text' => $maliciousContent,
            'folio_status' => 'draft',
        ]);

        $response->assertOk();

        $folio = Folio::findOrFail($response->json('data.id'));

        $this->assertDatabaseHas('folios', [
            'id' => $folio->id,
            'volume_id' => $volume->id,
            'folio_status' => 'draft',
        ]);

        $this->assertStringNotContainsString('<script>', $folio->folio_text);
        $this->assertStringContainsString('<p>Safe story paragraph text.</p>', $folio->folio_text);
    }

    #[Test]
    public function folio_inline_event_handlers_and_javascript_urls_are_stripped(): void
    {
        $user = User::factory()->member()->create();
        $persona = Persona::create([
            'user_id' => $user->id,
            'persona_name' => 'Sanitisation Persona',
            'persona_status' => 'active',
        ]);
        $volume = $this->createTestVolume();

        $dirtyContent = '<p onclick="steal()"><strong>Bold entry</strong> and '
            . '<a href="javascript:alert(1)">unsafe link</a></p>'
            . '<blockquote><p>Valid quote block.</p></blockquote>';

        $response = $this->actingAs($user)->postJson('/folios', [
            'volume_id' => $volume->id,
            'active_persona_id' => $persona->id,
            'folio_mode' => 'mission',
            'ic_day' => 2,
            'ic_time' => '1430',
            'scene_location' => 'Archive Deck',
            'content_tier_l' => 1,
            'content_tier_s' => 1,
            'content_tier_v' => 1,
            'folio_text' => $dirtyContent,
            'folio_status' => 'draft',
        ]);

        $response->assertOk();

        $folio = Folio::findOrFail($response->json('data.id'));

        $this->assertStringNotContainsString('onclick', $folio->folio_text);
        $this->assertStringNotContainsString('javascript:', $folio->folio_text);
        $this->assertStringContainsString('<strong>Bold entry</strong>', $folio->folio_text);
        $this->assertStringContainsString('<blockquote><p>Valid quote block.</p></blockquote>', $folio->folio_text);
    }

    #[Test]
    public function guest_cannot_create_or_save_a_folio(): void
    {
        $response = $this->postJson('/folios', [
            'folio_text' => '<p>Unauthenticated draft.</p>',
        ]);

        $response->assertUnauthorized();
    }

    #[Test]
    public function folio_creation_returns_validation_error_for_empty_payload(): void
    {
        $user = User::factory()->member()->create();

        $response = $this->actingAs($user)->postJson('/folios', []);

        $response->assertStatus(422);
    }

    // =========================================================================
    // SVG ASSET & SKIN ZIP SANITISATION
    // =========================================================================

    #[Test]
    public function clean_svg_upload_to_assets_is_accepted(): void
    {
        $admin = User::factory()->webmaster()->create();

        $cleanSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" fill="#10b981"/></svg>';
        $upload = UploadedFile::fake()->createWithContent('clean_badge.svg', $cleanSvg);

        $response = $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $upload,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $filename = (string) $response->json('data.filename');
        $savedPath = public_path('images/general/' . $filename);
        $this->cleanupPaths[] = $savedPath;

        $this->assertFileExists($savedPath);
        $this->assertStringContainsString('<circle', (string) File::get($savedPath));
    }

    #[Test]
    public function xss_payloads_are_stripped_from_uploaded_svg_assets(): void
    {
        $admin = User::factory()->webmaster()->create();

        $dirtySvg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert("xss")</script><rect width="50" height="50" fill="#ff0000" onclick="evil()"/></svg>';
        $upload = UploadedFile::fake()->createWithContent('dirty_icon.svg', $dirtySvg);

        $response = $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $upload,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $filename = (string) $response->json('data.filename');
        $savedPath = public_path('images/general/' . $filename);
        $this->cleanupPaths[] = $savedPath;

        $savedContent = (string) File::get($savedPath);
        $this->assertStringNotContainsString('<script', strtolower($savedContent));
        $this->assertStringNotContainsString('onload', strtolower($savedContent));
        $this->assertStringNotContainsString('onclick', strtolower($savedContent));
        $this->assertStringContainsString('<rect', $savedContent);
    }

    #[Test]
    public function malformed_xml_svg_upload_is_rejected_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $malformedSvg = '<svg xmlns="http://www.w3.org/2000/svg"><unclosed><script>alert(1)';
        $upload = UploadedFile::fake()->createWithContent('broken.svg', $malformedSvg);

        $response = $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $upload,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    #[Test]
    public function skin_zip_svg_files_are_sanitised_on_upload(): void
    {
        $admin = User::factory()->webmaster()->create();

        $zipPath = $this->createTemporaryZip([
            'css/theme.css' => ':root { --theme-base: #1a1a1aFF; }',
            'images/logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>evil()</script><path d="M0 0h10v10H0z"/></svg>',
        ]);

        $upload = new UploadedFile($zipPath, 'test_skin.zip', 'application/zip', null, true);

        $response = $this->actingAs($admin)->postJson('/admin/thematic-bindings/upload', [
            'skin_package' => $upload,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $directoryName = (string) $response->json('data.directory_name');
        $extractedPath = public_path('skins/' . $directoryName);
        $this->cleanupPaths[] = $extractedPath;

        $logoPath = $extractedPath . '/images/logo.svg';
        $this->assertFileExists($logoPath);

        $savedLogo = (string) File::get($logoPath);
        $this->assertStringNotContainsString('<script', strtolower($savedLogo));
        $this->assertStringNotContainsString('onload', strtolower($savedLogo));
        $this->assertStringContainsString('<path', $savedLogo);
    }

    #[Test]
    public function skin_zip_with_malformed_svg_is_rejected_and_rolled_back(): void
    {
        $admin = User::factory()->webmaster()->create();

        $zipPath = $this->createTemporaryZip([
            'css/theme.css' => ':root { --theme-base: #1a1a1aFF; }',
            'images/corrupt.svg' => '<svg><broken-xml',
        ]);

        $upload = new UploadedFile($zipPath, 'bad_skin.zip', 'application/zip', null, true);

        $response = $this->actingAs($admin)->postJson('/admin/thematic-bindings/upload', [
            'skin_package' => $upload,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }
}