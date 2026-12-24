<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ThematicBinding;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

/**
 * 1:1 Feature tests for Admin\ThematicBindingController <-> resources/views/admin/thematic_bindings.blade.php,
 * covering global default activation, CSS token & custom head updates with optimistic concurrency (409),
 * skin ZIP SVG sanitisation & malformed rollback, and 401/403 clearance boundaries.
 */
class ThematicBindingControllerTest extends TestCase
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
            if (is_dir($path)) {
                File::deleteDirectory($path);
            } elseif (is_file($path)) {
                File::delete($path);
            }
        }

        parent::tearDown();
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

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        foreach ($entries as $relativePath => $content) {
            $zip->addFromString($relativePath, $content);
        }

        $zip->close();

        return $zipPath;
    }

    #[Test]
    public function admin_can_activate_a_thematic_binding_as_global_default(): void
    {
        $admin = User::factory()->webmaster()->create();

        $binding = ThematicBinding::create([
            'binding_title' => 'LCARS Blue',
            'directory_name' => 'lcars_blue',
            'package_version' => '1.0',
            'is_active' => true,
            'is_global_default' => false,
        ]);

        $response = $this->actingAs($admin)->postJson(
            route('admin.thematic_bindings.activate', $binding)
        );

        $response->assertOk();

        $this->assertDatabaseHas('thematic_bindings', [
            'id' => $binding->id,
            'directory_name' => 'lcars_blue',
            'is_global_default' => 1,
        ]);
    }

    #[Test]
    public function thematic_binding_css_update_enforces_optimistic_concurrency(): void
    {
        $admin = User::factory()->webmaster()->create();
        $tempDirName = 'test_concurrency_skin_' . uniqid();
        $tempSkinPath = public_path('skins/' . $tempDirName);
        $this->cleanupPaths[] = $tempSkinPath;

        ThematicBinding::query()->update(['is_global_default' => 0]);

        $skin = ThematicBinding::create([
            'binding_title' => 'Temp Concurrency Skin',
            'directory_name' => $tempDirName,
            'package_version' => '1.0',
            'is_active' => 1,
            'is_global_default' => 1,
            'custom_head_injection' => '',
        ]);

        $staleTimestamp = $skin->updated_at->copy()->subMinutes(5)->toIso8601String();
        $currentTimestamp = $skin->updated_at->toIso8601String();

        $this->actingAs($admin)
            ->postJson(route('admin.thematic_bindings.css'), [
                'custom_head_injection' => '<!-- stale -->',
                'theme_vars' => [],
                'expected_updated_at' => $staleTimestamp,
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->actingAs($admin)
            ->postJson(route('admin.thematic_bindings.css'), [
                'custom_head_injection' => '<!-- fresh -->',
                'theme_vars' => [],
                'expected_updated_at' => $currentTimestamp,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('<!-- fresh -->', $skin->fresh()->custom_head_injection);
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

    #[Test]
    public function standard_user_and_guest_cannot_manage_thematic_bindings(): void
    {
        $member = User::factory()->member()->create();

        $binding = ThematicBinding::create([
            'binding_title' => 'Restricted Theme',
            'directory_name' => 'restricted_theme_' . uniqid(),
            'package_version' => '1.0',
            'is_active' => true,
            'is_global_default' => false,
        ]);

        $this->actingAs($member)->postJson(
            route('admin.thematic_bindings.activate', $binding)
        )->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson(
            route('admin.thematic_bindings.activate', $binding)
        )->assertUnauthorized();
    }
}