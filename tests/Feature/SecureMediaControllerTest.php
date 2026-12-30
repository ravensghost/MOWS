<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\MediaGovernanceProvider;
use App\Models\MediaCredit;
use App\Models\User;
use App\Services\PackBridgeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for GET /media/secure/{path} (SecureMediaController):
 * path-traversal rejection, core/* clearance, fail-closed PackBridgeService
 * governance dispatch, and private no-store response headers.
 */
class SecureMediaControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app(PackBridgeService::class)->flush();
    }

    protected function tearDown(): void
    {
        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function rejects_path_traversal_and_malformed_paths_with_404(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->get('/media/secure/core/../secret.webp')->assertNotFound();
        $this->actingAs($admin)->get('/media/secure/too_short.webp')->assertNotFound();
        $this->actingAs($admin)->get('/media/secure/core/only_two')->assertNotFound();
    }

    #[Test]
    public function core_scope_blocks_guests_and_standard_members_but_allows_authorised_admins(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('media/core/1/confidential.webp', 'binary-webp-data');

        $member = User::factory()->member()->create();
        $admin = User::factory()->webmaster()->create();

        $this->get('/media/secure/core/1/confidential.webp')->assertForbidden();
        $this->actingAs($member)->get('/media/secure/core/1/confidential.webp')->assertForbidden();

        $response = $this->actingAs($admin)->get('/media/secure/core/1/confidential.webp');

        $response->assertOk();
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    #[Test]
    public function core_scope_allows_original_uploader_via_media_credit(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('media/core/12/my_import.webp', 'binary-webp-data');

        $uploader = User::factory()->member()->create();
        $otherMember = User::factory()->member()->create();

        MediaCredit::create([
            'media_uri' => 'private/media/core/12/my_import.webp',
            'uploaded_by_user_id' => $uploader->id,
            'credit_status' => MediaCredit::STATUS_USER_PROVIDED,
            'is_private' => true,
        ]);

        $this->actingAs($otherMember)->get('/media/secure/core/12/my_import.webp')->assertForbidden();
        $this->actingAs($uploader)->get('/media/secure/core/12/my_import.webp')->assertOk();
    }

    #[Test]
    public function non_core_scope_fails_closed_when_unclaimed_and_honours_pack_bridge_decisions(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('media/story_library/99/spoiler.webp', 'secret-scene-image');

        $member = User::factory()->member()->create();

        // Unclaimed scope must fail closed with 403
        $this->actingAs($member)->get('/media/secure/story_library/99/spoiler.webp')->assertForbidden();

        // Register a granting provider
        app(PackBridgeService::class)->registerMediaGovernanceProvider(new class implements MediaGovernanceProvider
        {
            public function canAccessPrivatePath(?User $user, string $relativePath): ?bool
            {
                if (! str_starts_with($relativePath, 'story_library/')) {
                    return null;
                }

                return $user !== null;
            }

            public function protectedMediaPaths(): array
            {
                return [];
            }

            public function rewriteMediaPathReferences(string $oldPath, string $newPath): int
            {
                return 0;
            }

            public function resolveFocalPoint(string $absolutePath, array $context = []): ?array
            {
                return null;
            }
        }, 'story_library');

        auth()->logout();
        $this->get('/media/secure/story_library/99/spoiler.webp')->assertForbidden();
        $this->actingAs($member)->get('/media/secure/story_library/99/spoiler.webp')->assertOk();

        // Register an explicit deny provider — explicit false must override grant
        app(PackBridgeService::class)->registerMediaGovernanceProvider(new class implements MediaGovernanceProvider
        {
            public function canAccessPrivatePath(?User $user, string $relativePath): ?bool
            {
                return false;
            }

            public function protectedMediaPaths(): array
            {
                return [];
            }

            public function rewriteMediaPathReferences(string $oldPath, string $newPath): int
            {
                return 0;
            }

            public function resolveFocalPoint(string $absolutePath, array $context = []): ?array
            {
                return null;
            }
        }, 'maturity_shield');

        $this->actingAs($member)->get('/media/secure/story_library/99/spoiler.webp')->assertForbidden();
    }

    #[Test]
    public function returns_404_when_authorised_private_file_does_not_exist(): void
    {
        Storage::fake('local');
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->get('/media/secure/core/1/missing.webp')->assertNotFound();
    }
}
