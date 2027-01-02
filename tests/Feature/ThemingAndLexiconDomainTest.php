<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Pages\ThematicBindingsPage;
use App\Models\ThematicBinding;
use App\Models\User;
use App\Support\LexiconTranslationLoader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class ThemingAndLexiconDomainTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function authorised_staff_can_render_thematic_bindings_page(): void
    {
        $staff = $this->makeStaffUser(['access_admin', 'manage_thematic_bindings']);

        $this->actingAs($staff);

        Livewire::test(ThematicBindingsPage::class)
            ->assertSuccessful();
    }

    #[Test]
    public function unprivileged_member_cannot_access_thematic_bindings_page(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member);

        Livewire::test(ThematicBindingsPage::class)
            ->assertForbidden();
    }

    #[Test]
    public function active_global_default_thematic_binding_cannot_be_deleted_by_policy(): void
    {
        $staff = $this->makeStaffUser(['access_admin', 'manage_thematic_bindings']);

        $defaultSkin = ThematicBinding::query()->where('is_global_default', true)->first()
            ?? ThematicBinding::create([
                'binding_title' => 'Default Neutral',
                'directory_name' => 'default',
                'package_version' => '1.0.0',
                'is_active' => true,
                'is_global_default' => true,
                'header_show_banner' => true,
                'header_show_logo' => true,
                'header_show_title' => true,
            ]);

        $this->actingAs($staff);

        $this->assertFalse(
            $staff->can('delete', $defaultSkin),
            'The active global default Thematic Binding must never be deletable.'
        );
    }

    #[Test]
    public function thematic_binding_persists_typed_header_visibility_toggles(): void
    {
        $binding = ThematicBinding::create([
            'binding_title' => 'Header Toggle Test Skin',
            'directory_name' => 'header-toggle-test-skin',
            'package_version' => '1.0.0',
            'is_active' => true,
            'is_global_default' => false,
            'header_show_banner' => true,
            'header_show_logo' => false,
            'header_show_title' => false,
        ]);

        $fresh = $binding->fresh();

        $this->assertNotNull($fresh);
        $this->assertTrue($fresh->header_show_banner);
        $this->assertFalse($fresh->header_show_logo);
        $this->assertFalse($fresh->header_show_title);
    }

    #[Test]
    public function native_translator_resolves_cached_lexicon_overrides_cleanly(): void
    {
        $locale = 'en';
        $cacheKey = LexiconTranslationLoader::CACHE_KEY_PREFIX.$locale;

        Cache::put($cacheKey, [
            'site_builder_test_token' => 'Archive Navigation Override',
        ]);

        try {
            App::setLocale($locale);
            app('translator')->setLoaded([]);

            $this->assertSame('Archive Navigation Override', __('lexicon.site_builder_test_token'));
        } finally {
            Cache::forget($cacheKey);
            app('translator')->setLoaded([]);
        }
    }

    /**
     * @param  list<string>  $permissions
     */
    private function makeStaffUser(array $permissions): User
    {
        $user = User::factory()->create();

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
            $user->givePermissionTo($permission);
        }

        return $user;
    }
}
