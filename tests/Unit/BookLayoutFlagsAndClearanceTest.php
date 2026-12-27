<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Unit tests verifying Stage 3 Zone Layout Profiles, strict layout flag
 * validation (Strict No-Fallback Rule), eager-loading in scopePublishedWithLayout(),
 * and two-part Book Access Clearance evaluation.
 */
class BookLayoutFlagsAndClearanceTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function zone_layout_profiles_match_canonical_defaults(): void
    {
        $portal = Book::defaultLayoutAttributesForUrl('/');
        $this->assertSame('w-full', $portal['container_width']);
        $this->assertSame('horizontal', $portal['nav_orientation']);
        $this->assertSame('end', $portal['drawer_button_pos']);
        $this->assertSame('right', $portal['drawer_open_edge']);

        $reader = Book::defaultLayoutAttributesForUrl('/folios/123');
        $this->assertSame('max-w-container', $reader['container_width']);
        $this->assertSame('vertical', $reader['nav_orientation']);
        $this->assertSame('end', $reader['drawer_button_pos']);
        $this->assertSame('left', $reader['drawer_open_edge']);

        $admin = Book::defaultLayoutAttributesForUrl('/admin/command-centre');
        $this->assertSame('w-full', $admin['container_width']);
        $this->assertSame('vertical', $admin['nav_orientation']);
        $this->assertSame('start', $admin['drawer_button_pos']);
        $this->assertSame('right', $admin['drawer_open_edge']);
    }

    #[Test]
    public function resolve_layout_flags_enforces_strict_mode_and_rejects_invalid_values(): void
    {
        $book = Book::create([
            'book_title' => 'Strict Layout Test',
            'book_url' => '/strict-layout-'.uniqid(),
            'is_published' => true,
        ]);

        // Strict mode throws when flags have not been seeded yet
        $thrownOnMissing = false;
        try {
            $book->resolveLayoutFlags(strict: true);
        } catch (RuntimeException) {
            $thrownOnMissing = true;
        }
        $this->assertTrue($thrownOnMissing, 'Expected RuntimeException for missing layout flags in strict mode.');

        // Seed valid dock flags
        $book->setAttrs([
            'container_width' => 'w-full',
            'nav_orientation' => 'dock',
            'dock_edge' => 'right',
            'mobile_nav_mode' => 'bottom_bar',
            'drawer_button_pos' => 'start',
            'drawer_open_edge' => 'left',
        ]);

        $flags = $book->resolveLayoutFlags(strict: true);
        $this->assertSame('dock', $flags['nav_orientation']);
        $this->assertSame('right', $flags['dock_edge']);
        $this->assertSame('bottom_bar', $flags['mobile_nav_mode']);

        // Invalid value throws even in non-strict mode
        $book->setAttr('nav_orientation', 'diagonal');
        $this->expectException(RuntimeException::class);
        $book->resolveLayoutFlags(strict: false);
    }

    #[Test]
    public function scope_published_with_layout_eager_loads_book_attributes_without_extra_queries(): void
    {
        $book = Book::create([
            'book_title' => 'Eager Load Test',
            'book_url' => '/eager-layout-'.uniqid(),
            'is_published' => true,
        ]);

        $book->setAttrs(Book::defaultLayoutAttributesForUrl($book->book_url));

        $loaded = Book::forUrl($book->book_url)->publishedWithLayout()->firstOrFail();

        $this->assertTrue($loaded->relationLoaded('attributes'));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $flags = $loaded->resolveLayoutFlags(strict: true);

        $this->assertSame('max-w-container', $flags['container_width']);
        $this->assertCount(0, DB::getQueryLog());
    }

    #[Test]
    public function evaluate_access_for_enforces_public_guest_auth_and_permission_modes(): void
    {
        $book = Book::create([
            'book_title' => 'Access Test Book',
            'book_url' => '/access-test-'.uniqid(),
            'is_published' => true,
        ]);

        $member = User::factory()->member()->create();
        $webmaster = User::factory()->webmaster()->create();

        // Default public
        $this->assertTrue($book->evaluateAccessFor(null)['allowed']);
        $this->assertTrue($book->evaluateAccessFor($member)['allowed']);

        // Guest-only
        $book->setAttr('access_clearance', 'guest');
        $this->assertTrue($book->evaluateAccessFor(null)['allowed']);
        $this->assertSame('guest_required', $book->evaluateAccessFor($member)['reason']);

        // Auth-only
        $book->setAttr('access_clearance', 'auth');
        $this->assertSame('auth_required', $book->evaluateAccessFor(null)['reason']);
        $this->assertTrue($book->evaluateAccessFor($member)['allowed']);

        // Auth + required_permission
        $book->setAttr('required_permission', 'manage_books');
        $this->assertSame('auth_required', $book->evaluateAccessFor(null)['reason']);
        $this->assertSame('permission_denied', $book->evaluateAccessFor($member)['reason']);
        $this->assertTrue($book->evaluateAccessFor($webmaster)['allowed']);
    }
}
