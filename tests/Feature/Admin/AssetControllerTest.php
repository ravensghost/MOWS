<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\AssetController <-> resources/views/admin/assets.blade.php,
 * covering asset listing, MIME-validated uploads, SVG XSS sanitisation/rejection,
 * deletion, path-traversal guards, and 401/403/422 4-key AJAX responses.
 */
class AssetControllerTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    private array $cleanupPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanupPaths as $path) {
            if (is_file($path)) {
                File::delete($path);
            }
        }

        parent::tearDown();
    }

    /**
     * Build a minimal valid 1x1 transparent PNG binary for GD-independent upload tests.
     */
    private function tinyPngBinary(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
            true
        );
    }

    #[Test]
    public function admin_can_list_general_assets(): void
    {
        $admin = User::factory()->webmaster()->create();

        $directory = public_path('images/general');
        if (! File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $filename = 'gen_test_list_' . uniqid() . '.png';
        $fullPath = $directory . DIRECTORY_SEPARATOR . $filename;
        File::put($fullPath, $this->tinyPngBinary());
        $this->cleanupPaths[] = $fullPath;

        $response = $this->actingAs($admin)->getJson('/admin/assets');

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $items = $response->json('data');
        $matched = collect($items)->firstWhere('filename', $filename);

        $this->assertNotNull($matched);
        $this->assertStringContainsString('images/general/' . $filename, (string) $matched['url']);
        $this->assertStringEndsWith(' KB', (string) $matched['size']);
    }

    #[Test]
    public function admin_can_upload_valid_raster_and_clean_svg_assets(): void
    {
        $admin = User::factory()->webmaster()->create();

        // 1. Valid PNG raster upload
        $pngUpload = UploadedFile::fake()->createWithContent('site_banner.png', $this->tinyPngBinary());
        $pngResponse = $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $pngUpload,
        ]);

        $pngResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $pngFilename = (string) $pngResponse->json('data.filename');
        $pngPath = public_path('images/general/' . $pngFilename);
        $this->cleanupPaths[] = $pngPath;

        $this->assertStringStartsWith('gen_', $pngFilename);
        $this->assertStringEndsWith('.png', $pngFilename);
        $this->assertFileExists($pngPath);

        // 2. Clean SVG upload with XSS payload stripped
        $dirtySvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
            . '<script>alert("xss")</script>'
            . '<circle cx="12" cy="12" r="10" onload="evil()" fill="#38bdf8"/>'
            . '</svg>';
        $svgUpload = UploadedFile::fake()->createWithContent('emblem.svg', $dirtySvg);

        $svgResponse = $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $svgUpload,
        ]);

        $svgResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $svgFilename = (string) $svgResponse->json('data.filename');
        $svgPath = public_path('images/general/' . $svgFilename);
        $this->cleanupPaths[] = $svgPath;

        $this->assertFileExists($svgPath);
        $savedSvg = (string) File::get($svgPath);
        $this->assertStringNotContainsString('<script', $savedSvg);
        $this->assertStringNotContainsString('onload', $savedSvg);
        $this->assertStringContainsString('<circle', $savedSvg);
    }

    #[Test]
    public function store_rejects_disallowed_mime_types_missing_files_and_malformed_svg(): void
    {
        $admin = User::factory()->webmaster()->create();

        $invalidFile = UploadedFile::fake()->createWithContent('payload.txt', 'plain text is not an image');
        $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $invalidFile,
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['file']);

        $this->actingAs($admin)->postJson('/admin/assets', [])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['file']);

        $malformedSvg = UploadedFile::fake()->createWithContent(
            'broken.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10"></svg>'
        );
        $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $malformedSvg,
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    #[Test]
    public function admin_can_delete_asset_and_path_traversal_is_neutralised(): void
    {
        $admin = User::factory()->webmaster()->create();

        $directory = public_path('images/general');
        if (! File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $filename = 'gen_test_delete_' . uniqid() . '.png';
        $fullPath = $directory . DIRECTORY_SEPARATOR . $filename;
        File::put($fullPath, $this->tinyPngBinary());
        $this->cleanupPaths[] = $fullPath;

        $this->actingAs($admin)->deleteJson('/admin/assets', [
            'filename' => $filename,
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.filename', $filename);

        $this->assertFileDoesNotExist($fullPath);

        $this->actingAs($admin)->deleteJson('/admin/assets', [
            'filename' => 'does_not_exist_' . uniqid() . '.png',
        ])->assertNotFound()
            ->assertJsonPath('status', 'error');

        $this->actingAs($admin)->deleteJson('/admin/assets', [
            'filename' => '../../.env',
        ])->assertNotFound()
            ->assertJsonPath('status', 'error');

        $this->assertFileExists(base_path('.env'));
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_assets(): void
    {
        $member = User::factory()->member()->create();
        $upload = UploadedFile::fake()->createWithContent('blocked.png', $this->tinyPngBinary());

        $this->actingAs($member)->getJson('/admin/assets')->assertForbidden();
        $this->actingAs($member)->postJson('/admin/assets', ['file' => $upload])->assertForbidden();
        $this->actingAs($member)->deleteJson('/admin/assets', ['filename' => 'any.png'])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->getJson('/admin/assets')->assertUnauthorized();
        $this->postJson('/admin/assets', [])->assertUnauthorized();
        $this->deleteJson('/admin/assets', ['filename' => 'any.png'])->assertUnauthorized();
    }
}