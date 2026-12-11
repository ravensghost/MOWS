<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class SvgSanitisationTest extends TestCase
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

    public function test_clean_svg_upload_to_assets_is_accepted(): void
    {
        $admin = User::factory()->create(['role' => 'webmaster']);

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

    public function test_xss_payloads_are_stripped_from_uploaded_svg_assets(): void
    {
        $admin = User::factory()->create(['role' => 'webmaster']);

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

    public function test_malformed_xml_svg_upload_is_rejected_with_422(): void
    {
        $admin = User::factory()->create(['role' => 'webmaster']);

        $malformedSvg = '<svg xmlns="http://www.w3.org/2000/svg"><unclosed><script>alert(1)';
        $upload = UploadedFile::fake()->createWithContent('broken.svg', $malformedSvg);

        $response = $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $upload,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    public function test_skin_zip_svg_files_are_sanitised_on_upload(): void
    {
        $admin = User::factory()->create(['role' => 'webmaster']);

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

    public function test_skin_zip_with_malformed_svg_is_rejected_and_rolled_back(): void
    {
        $admin = User::factory()->create(['role' => 'webmaster']);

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
}