<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use App\Services\TableOfContentsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for App\Services\TableOfContentsService covering clearance filtering
 * and primary/drawer navigation separation.
 */
class TableOfContentsServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function build_navigation_filters_admin_and_auth_links_for_guests(): void
    {
        $service = app(TableOfContentsService::class);

        $preloadedLinks = [
            [
                'id' => 1,
                'translation_code_key' => 'public_label_Landing',
                'destination_url' => '/',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'required_permission' => null,
            ],
            [
                'id' => 2,
                'translation_code_key' => 'admin_label_CommandCentre',
                'destination_url' => '/admin/command-centre',
                'display_location' => 'drawer',
                'access_clearance' => 'admin',
                'required_permission' => 'access_admin',
            ],
        ];

        $guestNav = $service->buildNavigationForUser(null, $preloadedLinks, []);
        $this->assertCount(1, $guestNav['primaryNav']);
        $this->assertCount(0, $guestNav['drawerNav']);

        $admin = User::factory()->webmaster()->create();
        $adminNav = $service->buildNavigationForUser($admin, $preloadedLinks, []);
        $this->assertCount(1, $adminNav['primaryNav']);
        $this->assertCount(1, $adminNav['drawerNav']);
    }
}
