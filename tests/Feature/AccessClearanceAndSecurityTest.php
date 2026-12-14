<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Consolidated feature tests for authentication redirects, member profile updates,
 * Spatie role/permission boundaries, and Book module access clearance enforcement.
 */
class AccessClearanceAndSecurityTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function guests_are_redirected_away_from_protected_pages(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/admin/command-centre')->assertRedirect('/login');
        $this->get('/admin/candidate-petitions')->assertRedirect('/login');
    }

    #[Test]
    public function authenticated_users_can_view_their_dashboard(): void
    {
        $user = User::factory()->member()->create();

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    #[Test]
    public function user_can_update_profile_including_social_handles(): void
    {
        $user = User::factory()->member()->create();

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => 'Commander Test',
            'email' => 'commander@mows.engine',
            'twitter_handle' => '@testwriter',
            'facebook_handle' => 'testprofile',
        ]);

        $response->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame('Commander Test', $user->name);
        $this->assertSame('commander@mows.engine', $user->email);
        $this->assertSame('@testwriter', $user->twitter_handle);
        $this->assertSame('testprofile', $user->facebook_handle);
    }

    #[Test]
    public function standard_users_cannot_access_admin_routes_or_mutate_configurations(): void
    {
        $user = User::factory()->member()->create();

        $this->actingAs($user)->get('/admin/command-centre')->assertForbidden();
        $this->actingAs($user)->get('/admin/candidate-petitions')->assertForbidden();
        $this->actingAs($user)->get('/admin/users')->assertForbidden();
        $this->actingAs($user)
            ->postJson('/admin/configurations/update', ['settings' => ['site_name' => 'Blocked']])
            ->assertForbidden();
    }

    #[Test]
    public function webmaster_can_access_admin_command_centre(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->get('/admin/command-centre')->assertOk();
    }

    #[Test]
    public function petition_reviewers_can_access_petition_queue_without_user_or_settings_access(): void
    {
        $reviewerRole = Role::firstOrCreate([
            'name' => 'app_reviewer',
            'guard_name' => 'web',
        ]);
        $reviewerRole->syncPermissions(['applications_vote']);

        $staffUser = User::factory()->create(['role' => 'user']);
        $staffUser->syncRoles([$reviewerRole]);

        $this->actingAs($staffUser)->get('/admin/candidate-petitions')->assertOk();
        $this->actingAs($staffUser)->get('/admin/users')->assertForbidden();
        $this->actingAs($staffUser)
            ->postJson('/admin/configurations/update', ['settings' => ['site_name' => 'Blocked']])
            ->assertForbidden();
    }

    #[Test]
    public function book_modules_require_their_configured_access_clearance(): void
    {
        $secretText = 'CLASSIFIED_COUNCIL_EYES_ONLY_WIDGET_TEXT';
        $gridModule = (object) [
            'id' => 1,
            'grid_module_title' => 'Content',
            'column_span' => 12,
            'row_span' => 1,
        ];
        $module = (object) [
            'module_token' => 'document',
            'module_default_settings' => [],
            'pivot' => (object) [
                'is_visible' => true,
                'grid_module_id' => 1,
                'module_sort_order' => 0,
                'access_clearance' => 'applications_view',
                'book_config' => ['title' => 'Council Box', 'content' => "<p>{$secretText}</p>"],
            ],
        ];
        $book = (object) [
            'grid' => (object) ['gridModules' => collect([$gridModule])],
            'modules' => collect([$module]),
        ];

        $standardUser = User::factory()->member()->create();
        $this->actingAs($standardUser);
        $hiddenContent = Blade::render('<x-grid-wrapper :book="$book" />', ['book' => $book]);
        $this->assertStringNotContainsString($secretText, $hiddenContent);

        $councilUser = User::factory()->member()->create();
        $councilUser->givePermissionTo('applications_view');
        $this->actingAs($councilUser);
        $visibleContent = Blade::render('<x-grid-wrapper :book="$book" />', ['book' => $book]);
        $this->assertStringContainsString($secretText, $visibleContent);
    }

    #[Test]
    public function admin_can_create_access_clearance_role(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson(route('admin.access_clearance_roles.store'), [
            'name' => 'Fleet Overseer',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('roles', [
            'name' => 'Fleet Overseer',
            'guard_name' => 'web',
        ]);
    }

    #[Test]
    public function standard_user_cannot_create_access_clearance_role(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson(route('admin.access_clearance_roles.store'), [
            'name' => 'Unauthorised Role',
        ])->assertForbidden();
    }
}