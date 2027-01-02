<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ContainerWidth;
use App\Enums\DockEdge;
use App\Enums\DrawerButtonPosition;
use App\Enums\DrawerEdge;
use App\Enums\MobileNavMode;
use App\Enums\NavOrientation;
use App\Filament\Pages\GridBuilderPage;
use App\Filament\Resources\Books\Pages\CreateBook;
use App\Filament\Resources\Books\Pages\ListBooks;
use App\Filament\Resources\Grids\Pages\ListGrids;
use App\Filament\Resources\Modules\Pages\ListModules;
use App\Filament\Resources\RouteAliases\Pages\ListRouteAliases;
use App\Filament\Resources\TableOfContentParameters\Pages\ListTableOfContentParameters;
use App\Filament\Resources\TableOfContents\Pages\ListTableOfContents;
use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class SiteBuilderDomainTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function authorised_staff_can_render_site_builder_filament_resources_and_grid_builder(): void
    {
        $staff = $this->makeStaffUser([
            'access_admin',
            'manage_books',
            'manage_table_of_contents',
        ]);

        $this->actingAs($staff);

        Livewire::test(ListBooks::class)->assertSuccessful();
        Livewire::test(ListGrids::class)->assertSuccessful();
        Livewire::test(ListModules::class)->assertSuccessful();
        Livewire::test(ListTableOfContents::class)->assertSuccessful();
        Livewire::test(ListTableOfContentParameters::class)->assertSuccessful();
        Livewire::test(ListRouteAliases::class)->assertSuccessful();
        Livewire::test(GridBuilderPage::class)->assertSuccessful();
    }

    #[Test]
    public function staff_can_create_a_book_via_filament_form_with_typed_layout_flags(): void
    {
        $staff = $this->makeStaffUser(['access_admin', 'manage_books']);

        $this->actingAs($staff);

        Livewire::test(CreateBook::class)
            ->fillForm([
                'book_title' => 'Codex Primary',
                'book_url' => 'codex-primary',
                'is_published' => true,
                'container_width' => ContainerWidth::Boxed->value,
                'nav_orientation' => NavOrientation::Horizontal->value,
                'dock_edge' => DockEdge::Left->value,
                'mobile_nav_mode' => MobileNavMode::Drawer->value,
                'drawer_button_pos' => DrawerButtonPosition::End->value,
                'drawer_open_edge' => DrawerEdge::Right->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('books', [
            'book_title' => 'Codex Primary',
            'book_url' => '/codex-primary',
            'container_width' => ContainerWidth::Boxed->value,
            'nav_orientation' => NavOrientation::Horizontal->value,
        ]);
    }

    #[Test]
    public function unprivileged_member_cannot_access_book_management_or_grid_builder(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member);

        Livewire::test(ListBooks::class)->assertForbidden();
        Livewire::test(GridBuilderPage::class)->assertForbidden();
    }

    #[Test]
    public function core_recovery_book_deletion_is_blocked_by_policy(): void
    {
        $staff = $this->makeStaffUser(['access_admin', 'manage_books']);

        $recoveryBook = Book::query()->where('book_url', '/')->first()
            ?? Book::create([
                'book_title' => 'Landing',
                'book_url' => '/',
                'is_published' => true,
            ]);

        $this->actingAs($staff);

        $this->assertFalse(
            $staff->can('delete', $recoveryBook),
            'Staff must never be authorised to delete the locked core recovery Book (/).'
        );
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
