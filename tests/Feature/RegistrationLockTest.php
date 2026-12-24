<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Configuration;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Feature tests for Core: Permission-Gated Registration Lock across
 * Global Configurations, GET/POST /register, AuditLogService, and <x-modal type="auth">.
 */
class RegistrationLockTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => 'access_admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage_configurations', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage_registration_lock', 'guard_name' => 'web']);
    }

    #[Test]
    public function authorised_staff_can_lock_and_unlock_registration_with_audit_logs(): void
    {
        $staff = User::factory()->create();
        $staff->givePermissionTo(['access_admin', 'manage_configurations', 'manage_registration_lock']);

        Configuration::updateOrCreate(
            ['configuration_token' => 'registration_locked'],
            ['configuration_payload' => '0']
        );

        // Lock registration
        $this->actingAs($staff)
            ->postJson(route('admin.configurations.update'), [
                'configuration_token' => 'registration_locked',
                'configuration_payload' => '1',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'registration_locked',
            'configuration_payload' => '1',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->id,
            'action' => 'registration.locked',
        ]);

        // Unlock registration
        $this->actingAs($staff)
            ->postJson(route('admin.configurations.update'), [
                'configuration_token' => 'registration_locked',
                'configuration_payload' => '0',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'registration_locked',
            'configuration_payload' => '0',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $staff->id,
            'action' => 'registration.unlocked',
        ]);
    }

    #[Test]
    public function staff_without_manage_registration_lock_permission_receive_403(): void
    {
        $configStaff = User::factory()->create();
        $configStaff->givePermissionTo(['access_admin', 'manage_configurations']);

        Configuration::updateOrCreate(
            ['configuration_token' => 'registration_locked'],
            ['configuration_payload' => '0']
        );

        $this->actingAs($configStaff)
            ->postJson(route('admin.configurations.update'), [
                'configuration_token' => 'registration_locked',
                'configuration_payload' => '1',
            ])
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'registration_locked',
            'configuration_payload' => '0',
        ]);

        $this->assertSame(0, AuditLog::where('action', 'registration.locked')->where('user_id', $configStaff->id)->count());
    }

    #[Test]
    public function locked_registration_blocks_get_and_post_register(): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => 'registration_locked'],
            ['configuration_payload' => '1']
        );
        Configuration::updateOrCreate(
            ['configuration_token' => 'antibot_honeypot_enabled'],
            ['configuration_payload' => '0']
        );
        Configuration::updateOrCreate(
            ['configuration_token' => 'antibot_qa_enabled'],
            ['configuration_payload' => '0']
        );

        // Browser GET /register redirects home with error and does not open register tab
        $this->get('/register')
            ->assertRedirect('/')
            ->assertSessionHas('error')
            ->assertSessionMissing('open_auth_modal');

        // JSON GET /register returns 403 on 4-key contract
        $this->getJson('/register')
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        // JSON POST /register returns 403 on 4-key contract and creates no user
        $this->postJson('/register', [
            'name' => 'Blocked Visitor',
            'email' => 'blocked.visitor@example.test',
            'password' => 'StrongPass!12345',
            'password_confirmation' => 'StrongPass!12345',
            'age_confirmed' => '1',
            'terms_accepted' => '1',
        ])
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseMissing('users', [
            'email' => 'blocked.visitor@example.test',
        ]);
    }

    #[Test]
    public function unlocked_registration_allows_get_and_post_register(): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => 'registration_locked'],
            ['configuration_payload' => '0']
        );
        Configuration::updateOrCreate(
            ['configuration_token' => 'antibot_honeypot_enabled'],
            ['configuration_payload' => '0']
        );
        Configuration::updateOrCreate(
            ['configuration_token' => 'antibot_qa_enabled'],
            ['configuration_payload' => '0']
        );

        $this->get('/register')
            ->assertRedirect('/')
            ->assertSessionHas('open_auth_modal', 'register');

        $this->postJson('/register', [
            'name' => 'Welcome Member',
            'email' => 'welcome.member@example.test',
            'password' => 'StrongPass!12345',
            'password_confirmation' => 'StrongPass!12345',
            'age_confirmed' => '1',
            'terms_accepted' => '1',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('users', [
            'email' => 'welcome.member@example.test',
        ]);
    }

    #[Test]
    public function auth_modal_hides_register_controls_when_registration_is_locked(): void
    {
        View::share('globalSettings', [
            'registration_locked' => '1',
            'minimum_joining_age' => '13',
        ]);

        $lockedHtml = Blade::render('<x-modal type="auth" />');

        $this->assertStringContainsString('registrationLocked: true', $lockedHtml);
        $this->assertStringContainsString('Public account registration is currently closed.', $lockedHtml);
        $this->assertStringNotContainsString('action="/register"', $lockedHtml);

        View::share('globalSettings', [
            'registration_locked' => '0',
            'minimum_joining_age' => '13',
        ]);

        $openHtml = Blade::render('<x-modal type="auth" />');

        $this->assertStringContainsString('registrationLocked: false', $openHtml);
        $this->assertStringContainsString('action="/register"', $openHtml);
    }
}
