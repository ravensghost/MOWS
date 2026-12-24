<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Book;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\BookController <-> resources/views/admin/books.blade.php,
 * covering Book CRUD & URL normalisation, optimistic concurrency (409) on Books & module configs,
 * codeless-first core recovery Book guardrails, reserved-prefix collision checks,
 * self-healing loadSystemBook(), and 401/403/422 clearance boundaries.
 */
class BookControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_create_a_book_with_a_normalised_public_url(): void
    {
        $admin = User::factory()->webmaster()->create();
        $slug = 'custom-lore-hub-' . uniqid();

        $response = $this->actingAs($admin)->postJson('/admin/books', [
            'book_title' => 'Custom Lore Hub',
            'book_url' => $slug,
            'is_published' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('books', [
            'book_title' => 'Custom Lore Hub',
            'book_url' => '/' . $slug,
            'is_published' => 1,
        ]);
    }

    #[Test]
    public function book_update_rejects_stale_timestamp_and_accepts_current_timestamp(): void
    {
        $admin = User::factory()->webmaster()->create();

        $book = Book::create([
            'book_title' => 'Concurrency Test Book',
            'book_url' => '/concurrency-test-book-' . uniqid(),
            'is_published' => true,
        ]);

        $staleTimestamp = $book->updated_at->copy()->subMinutes(5)->toIso8601String();
        $currentTimestamp = $book->updated_at->toIso8601String();

        $this->actingAs($admin)
            ->putJson(route('admin.books.update', $book), [
                'book_title' => 'Stale Overwrite Attempt',
                'book_url' => $book->book_url,
                'is_published' => true,
                'expected_updated_at' => $staleTimestamp,
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->assertSame('Concurrency Test Book', $book->fresh()->book_title);

        $this->actingAs($admin)
            ->putJson(route('admin.books.update', $book), [
                'book_title' => 'Updated Book Title',
                'book_url' => $book->book_url,
                'is_published' => true,
                'expected_updated_at' => $currentTimestamp,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('Updated Book Title', $book->fresh()->book_title);
    }

    #[Test]
    public function book_module_config_update_enforces_optimistic_concurrency(): void
    {
        $admin = User::factory()->webmaster()->create();

        $book = Book::create([
            'book_title' => 'Module Config Book',
            'book_url' => '/module-config-book-' . uniqid(),
            'is_published' => true,
        ]);

        $module = Module::create([
            'module_title' => 'Concurrency Test Module',
            'module_token' => 'concurrency_test_module_' . uniqid(),
        ]);

        $staleTimestamp = $book->updated_at->copy()->subMinutes(10)->toIso8601String();
        $currentTimestamp = $book->updated_at->toIso8601String();

        $this->actingAs($admin)
            ->putJson("/admin/books/{$book->id}/modules/{$module->id}/config", [
                'book_config' => ['title' => 'Stale Title'],
                'expected_updated_at' => $staleTimestamp,
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->actingAs($admin)
            ->putJson("/admin/books/{$book->id}/modules/{$module->id}/config", [
                'book_config' => ['title' => 'Fresh Title'],
                'expected_updated_at' => $currentTimestamp,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['module_id', 'book_config', 'updated_at'],
                'redirect',
            ]);
    }

    #[Test]
    public function core_recovery_books_cannot_be_deleted_unpublished_or_retargeted(): void
    {
        $admin = User::factory()->webmaster()->create();

        $coreBook = Book::firstOrCreate(
            ['book_url' => '/admin/books'],
            ['book_title' => 'Books & Grids', 'is_published' => true]
        );

        $this->actingAs($admin)
            ->deleteJson("/admin/books/{$coreBook->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('books', ['id' => $coreBook->id]);

        $this->actingAs($admin)
            ->putJson("/admin/books/{$coreBook->id}", [
                'book_title' => 'Books & Grids',
                'book_url' => '/admin/books',
                'is_published' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($admin)
            ->putJson("/admin/books/{$coreBook->id}", [
                'book_title' => 'Books & Grids',
                'book_url' => '/custom-books-moved',
                'is_published' => true,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    #[Test]
    public function custom_books_cannot_collide_with_reserved_route_prefixes(): void
    {
        $admin = User::factory()->webmaster()->create();

        foreach (['/setup', '/setup/custom', '/login', '/api/custom', '/media/secure'] as $reservedUrl) {
            $this->actingAs($admin)
                ->postJson('/admin/books', [
                    'book_title' => 'Reserved Collision Test',
                    'book_url' => $reservedUrl,
                    'is_published' => true,
                ])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error');
        }
    }

    #[Test]
    public function load_system_book_self_heals_when_admin_book_is_missing(): void
    {
        $admin = User::factory()->webmaster()->create();

        Book::where('book_url', '/admin/books')->delete();

        $this->actingAs($admin)
            ->get('/admin/books')
            ->assertOk();
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_books(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->postJson('/admin/books', [
                'book_title' => 'Blocked Book',
                'book_url' => '/blocked-book',
                'is_published' => true,
            ])
            ->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson('/admin/books', [
            'book_title' => 'Guest Book',
            'book_url' => '/guest-book',
            'is_published' => true,
        ])->assertUnauthorized();
    }
}