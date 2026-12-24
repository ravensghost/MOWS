<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\AuditLogController <-> resources/views/admin/audit_logs.blade.php,
 * covering immutable AuditLog recording, admin filtering, 28-day archive rotation/pruning,
 * webmaster-only archive downloads, path-traversal guards, and clearance checks.
 */
class AuditLogControllerTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    private array $createdArchives = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(AuditLogService::PRUNE_CACHE_KEY);
    }

    protected function tearDown(): void
    {
        $disk = Storage::disk('local');
        foreach ($this->createdArchives as $relativePath) {
            if ($disk->exists($relativePath)) {
                $disk->delete($relativePath);
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function audit_log_service_records_immutable_entries(): void
    {
        $admin = User::factory()->webmaster()->create();
        $service = app(AuditLogService::class);

        $entry = $service->record(
            $admin,
            'configuration.updated',
            $admin,
            ['changed_keys' => ['site_name']],
            '127.0.0.1'
        );

        $this->assertDatabaseHas('audit_logs', [
            'id' => $entry->id,
            'user_id' => $admin->id,
            'action' => 'configuration.updated',
            'target_type' => 'User',
            'target_id' => $admin->id,
            'ip_address' => '127.0.0.1',
        ]);
    }

    #[Test]
    public function admins_can_view_and_filter_audit_logs_while_standard_users_and_guests_are_blocked(): void
    {
        $webmaster = User::factory()->webmaster()->create();
        $standardUser = User::factory()->member()->create();
        $service = app(AuditLogService::class);

        $service->record($webmaster, 'role.updated', null, 'Updated reviewer permissions', '10.0.0.1');
        $service->record($webmaster, 'folio.deleted', null, 'Deleted spam folio #42', '10.0.0.1');

        $this->get('/admin/audit-logs')
            ->assertRedirect('/login');

        $this->actingAs($standardUser)
            ->get('/admin/audit-logs')
            ->assertForbidden();

        $response = $this->actingAs($webmaster)
            ->get('/admin/audit-logs?action=folio.deleted');

        $response->assertOk()
            ->assertSee('Deleted spam folio #42')
            ->assertDontSee('Updated reviewer permissions');
    }

    #[Test]
    public function records_older_than_28_days_are_archived_to_private_storage_and_pruned(): void
    {
        $webmaster = User::factory()->webmaster()->create();
        $service = app(AuditLogService::class);

        $oldEntry = AuditLog::create([
            'user_id' => $webmaster->id,
            'action' => 'configuration.updated',
            'target_type' => 'Configuration',
            'target_id' => 1,
            'summary' => 'Expired entry slated for 28-day archive',
            'ip_address' => '192.168.1.10',
            'created_at' => now()->subDays(30),
        ]);

        $recentEntry = AuditLog::create([
            'user_id' => $webmaster->id,
            'action' => 'role.updated',
            'target_type' => 'Role',
            'target_id' => 2,
            'summary' => 'Fresh entry that must remain in MySQL',
            'ip_address' => '192.168.1.10',
            'created_at' => now()->subDays(2),
        ]);

        $archiveFilename = $service->maybeRotateAndPrune();

        $this->assertNotNull($archiveFilename);
        $relativePath = AuditLogService::ARCHIVE_DIRECTORY . '/' . $archiveFilename;
        $this->createdArchives[] = $relativePath;

        $disk = Storage::disk('local');
        $this->assertTrue($disk->exists($relativePath));
        $archiveContents = (string) $disk->get($relativePath);
        $this->assertStringContainsString('Expired entry slated for 28-day archive', $archiveContents);
        $this->assertStringNotContainsString('Fresh entry that must remain in MySQL', $archiveContents);

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldEntry->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recentEntry->id]);
        $this->assertTrue(Cache::has(AuditLogService::PRUNE_CACHE_KEY));
    }

    #[Test]
    public function only_webmasters_can_download_private_archives_and_path_traversal_is_blocked(): void
    {
        $webmaster = User::factory()->webmaster()->create();

        $staff = User::factory()->create(['role' => 'admin']);
        $staff->givePermissionTo(Permission::firstOrCreate([
            'name' => 'access_admin',
            'guard_name' => 'web',
        ]));

        $filename = 'audit_archive_test_' . uniqid() . '.txt';
        $relativePath = AuditLogService::ARCHIVE_DIRECTORY . '/' . $filename;
        $this->createdArchives[] = $relativePath;

        Storage::disk('local')->put($relativePath, "Sample private archive content\n");

        // Non-webmaster admin is forbidden from downloading private archives.
        $this->actingAs($staff)
            ->get("/admin/audit-logs/archives/{$filename}")
            ->assertForbidden();

        // Webmaster downloads cleanly.
        $this->actingAs($webmaster)
            ->get("/admin/audit-logs/archives/{$filename}")
            ->assertOk()
            ->assertHeader('content-type', 'text/plain; charset=UTF-8');

        // Path traversal attempt is rejected with 404.
        $this->actingAs($webmaster)
            ->get('/admin/audit-logs/archives/..%2F.env')
            ->assertNotFound();
    }

    #[Test]
    public function privileged_controller_actions_automatically_record_audit_logs(): void
    {
        $webmaster = User::factory()->webmaster()->create();

        $this->actingAs($webmaster)
            ->postJson('/admin/configurations/update', [
                'settings' => [
                    'site_name' => 'MOWS Audit Verification',
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $webmaster->id,
            'action' => 'configuration.updated',
        ]);

        $this->actingAs($webmaster)
            ->postJson(route('admin.access_clearance_roles.store'), [
                'name' => 'audit_verified_role',
            ])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $webmaster->id,
            'action' => 'role.created',
        ]);
    }
}