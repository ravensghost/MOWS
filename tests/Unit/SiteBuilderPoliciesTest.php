<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Book;
use App\Models\RouteAlias;
use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\ThematicBinding;
use App\Models\User;
use App\Policies\BookPolicy;
use App\Policies\GridPolicy;
use App\Policies\ModulePolicy;
use App\Policies\RouteAliasPolicy;
use App\Policies\TableOfContentParameterPolicy;
use App\Policies\TableOfContentPolicy;
use App\Policies\ThematicBindingPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SiteBuilderPoliciesTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    /**
     * Build a lightweight in-memory User stub with explicit Spatie permission checks
     * while preserving a zero-argument constructor for Laravel's #[ObservedBy] boot.
     *
     * @param  list<string>  $permissions
     */
    private function makeUserWithPermissions(array $permissions, string $role = 'user'): User
    {
        $user = new class(['role' => $role]) extends User
        {
            /** @var list<string> */
            public array $grantedPermissions = [];

            public function can($abilities, $arguments = []): bool
            {
                return is_string($abilities) && in_array($abilities, $this->grantedPermissions, true);
            }

            public function hasRole($roles, ?string $guard = null): bool
            {
                return $this->role === $roles;
            }
        };

        $user->grantedPermissions = $permissions;

        return $user;
    }

    #[Test]
    public function book_policy_protects_core_recovery_urls_from_deletion(): void
    {
        $policy = new BookPolicy;
        $editor = $this->makeUserWithPermissions(['manage_books']);
        $guest = $this->makeUserWithPermissions([]);

        $landing = new Book(['book_url' => '/']);
        $custom = new Book(['book_url' => '/custom-lore']);

        $this->assertTrue($policy->viewAny($editor));
        $this->assertFalse($policy->viewAny($guest));
        $this->assertFalse($policy->delete($editor, $landing));
        $this->assertTrue($policy->delete($editor, $custom));
    }

    #[Test]
    public function table_of_content_and_parameter_policies_protect_locked_system_records(): void
    {
        $tocPolicy = new TableOfContentPolicy;
        $paramPolicy = new TableOfContentParameterPolicy;
        $manager = $this->makeUserWithPermissions(['manage_table_of_contents']);

        $lockedLink = new TableOfContent(['destination_url' => '/dashboard']);
        $customLink = new TableOfContent(['destination_url' => '/custom-page']);

        $this->assertFalse($tocPolicy->delete($manager, $lockedLink));
        $this->assertTrue($tocPolicy->delete($manager, $customLink));

        $lockedParam = new TableOfContentParameter(['parameter_mode' => 'display_location']);
        $customParam = new TableOfContentParameter(['parameter_mode' => 'group']);

        $this->assertFalse($paramPolicy->delete($manager, $lockedParam));
        $this->assertTrue($paramPolicy->delete($manager, $customParam));
    }

    #[Test]
    public function thematic_binding_policy_enforces_default_skin_and_demo_mode_locks(): void
    {
        $policy = new ThematicBindingPolicy;
        $manager = $this->makeUserWithPermissions(['manage_thematic_bindings']);

        $defaultSkin = new ThematicBinding(['is_global_default' => true]);
        $extraSkin = new ThematicBinding(['is_global_default' => false]);

        config(['app.demo_mode' => false]);
        $this->assertFalse($policy->delete($manager, $defaultSkin));
        $this->assertTrue($policy->delete($manager, $extraSkin));

        config(['app.demo_mode' => true]);
        $this->assertFalse($policy->update($manager, $extraSkin));
        $this->assertFalse($policy->delete($manager, $extraSkin));
    }

    #[Test]
    public function module_grid_and_route_alias_policies_enforce_permissions(): void
    {
        $modulePolicy = new ModulePolicy;
        $gridPolicy = new GridPolicy;
        $aliasPolicy = new RouteAliasPolicy;

        $builder = $this->makeUserWithPermissions(['manage_books']);
        $configAdmin = $this->makeUserWithPermissions(['manage_configurations']);
        $member = $this->makeUserWithPermissions([]);

        $this->assertTrue($modulePolicy->sync($builder));
        $this->assertFalse($modulePolicy->sync($member));
        $this->assertTrue($gridPolicy->create($builder));
        $this->assertFalse($gridPolicy->create($member));
        $this->assertTrue($aliasPolicy->update($configAdmin, new RouteAlias));
        $this->assertFalse($aliasPolicy->update($member, new RouteAlias));
    }
}
