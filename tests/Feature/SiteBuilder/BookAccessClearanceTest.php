<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Grid;
use App\Models\GridModule;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests verifying server-side two-part Book Access Clearance
 * (`public`, `guest`, `auth` + optional Spatie `required_permission`) in PortalController.
 */
class BookAccessClearanceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function createPublishedBookWithGrid(string $slug): Book
    {
        $grid = Grid::create(['grid_title' => 'Clearance Test Grid '.uniqid()]);
        foreach (Book::RESERVED_SHELL_SLOTS as $idx => $slot) {
            GridModule::create([
                'grid_id' => $grid->id,
                'grid_module_title' => $slot,
                'column_span' => 12,
                'row_span' => 1,
                'grid_module_sort_order' => $idx,
            ]);
        }

        $book = Book::create([
            'book_title' => 'Clearance Book',
            'book_url' => '/'.$slug,
            'is_published' => true,
            'grid_id' => $grid->id,
        ]);

        $book->setAttrs(Book::defaultLayoutAttributesForUrl($book->book_url));

        return $book;
    }

    #[Test]
    public function auth_only_book_redirects_guests_to_login_and_returns_403_for_ajax(): void
    {
        $slug = 'members-only-'.uniqid();
        $book = $this->createPublishedBookWithGrid($slug);
        $book->setAttr('access_clearance', 'auth');

        $this->get('/'.$slug)->assertRedirect('/login');
        $this->getJson('/'.$slug)
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        $member = User::factory()->member()->create();
        $this->actingAs($member)->get('/'.$slug)->assertOk();
    }

    #[Test]
    public function permission_gated_book_blocks_unauthorised_members_with_403_and_allows_webmaster(): void
    {
        $slug = 'command-briefing-'.uniqid();
        $book = $this->createPublishedBookWithGrid($slug);
        $book->setAttrs([
            'access_clearance' => 'auth',
            'required_permission' => 'manage_books',
        ]);

        $this->get('/'.$slug)->assertRedirect('/login');

        $member = User::factory()->member()->create();
        $this->actingAs($member)->get('/'.$slug)->assertForbidden();

        $webmaster = User::factory()->webmaster()->create();
        $this->actingAs($webmaster)->get('/'.$slug)->assertOk();
    }

    #[Test]
    public function guest_only_book_allows_guests_and_redirects_authenticated_members_to_dashboard(): void
    {
        $slug = 'welcome-guests-'.uniqid();
        $book = $this->createPublishedBookWithGrid($slug);
        $book->setAttr('access_clearance', 'guest');

        $this->get('/'.$slug)->assertOk();

        $member = User::factory()->member()->create();
        $this->actingAs($member)->get('/'.$slug)->assertRedirect('/dashboard');
        $this->actingAs($member)->getJson('/'.$slug)->assertForbidden();
    }
}
