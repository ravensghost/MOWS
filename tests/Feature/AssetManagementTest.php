<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for general site asset listing, MIME-validated uploads,
 * file deletion, path-traversal protection, and access clearance guards.
 */
class AssetManagementTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    private array $cleanupPaths = [];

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
    public function admin_can_upload_a_valid_raster_image_asset(): void
    {
        $admin = User::factory()->webmaster()->create();

        $upload = UploadedFile::fake()->createWithContent('site_banner.png', $this->tinyPngBinary());

        $response = $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $upload,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $filename = (string) $response->json('data.filename');
        $savedPath = public_path('images/general/' . $filename);
        $this->cleanupPaths[] = $savedPath;

        $this->assertStringStartsWith('gen_', $filename);
        $this->assertStringEndsWith('.png', $filename);
        $this->assertFileExists($savedPath);
        $this->assertStringContainsString('images/general/' . $filename, (string) $response->json('data.url'));
    }

    #[Test]
    public function store_rejects_disallowed_mime_types_and_missing_files(): void
    {
        $admin = User::factory()->webmaster()->create();

        $invalidFile = UploadedFile::fake()->createWithContent('payload.txt', 'plain text is not an image');

        $this->actingAs($admin)->postJson('/admin/assets', [
            'file' => $invalidFile,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        $this->actingAs($admin)->postJson('/admin/assets', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    #[Test]
    public function admin_can_delete_an_existing_asset(): void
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

        $response = $this->actingAs($admin)->deleteJson('/admin/assets', [
            'filename' => $filename,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.filename', $filename);

        $this->assertFileDoesNotExist($fullPath);
    }

    #[Test]
    public function destroy_returns_404_for_missing_file_and_neutralises_path_traversal(): void
    {
        $admin = User::factory()->webmaster()->create();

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
    public function standard_user_cannot_list_upload_or_delete_assets(): void
    {
        $member = User::factory()->member()->create();
        $upload = UploadedFile::fake()->createWithContent('blocked.png', $this->tinyPngBinary());

        $this->actingAs($member)->getJson('/admin/assets')
            ->assertForbidden();

        $this->actingAs($member)->postJson('/admin/assets', [
            'file' => $upload,
        ])->assertForbidden();

        $this->actingAs($member)->deleteJson('/admin/assets', [
            'filename' => 'any.png',
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_manage_assets(): void
    {
        $this->getJson('/admin/assets')
            ->assertUnauthorized();

        $this->postJson('/admin/assets', [])
            ->assertUnauthorized();

        $this->deleteJson('/admin/assets', [
            'filename' => 'any.png',
        ])->assertUnauthorized();
    }
}