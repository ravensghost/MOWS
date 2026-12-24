<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\TableOfContent;
use App\Models\TableOfContentParameter;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\TableOfContentsController <-> resources/views/admin/table_of_contents.blade.php,
 * covering Table of Contents entry CRUD, optimistic concurrency (409),
 * codeless-first unsafe URI / core recovery link / circular parent loop guardrails,
 * and 401/403/422 clearance boundaries.
 */
class TableOfContentsControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function seedCoreParameters(): void
    {
        TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'display_location', 'parameter_value' => 'primary'],
            ['parameter_title' => 'label_TableOfContents_Primary', 'parameter_sort_order' => 10]
        );

        TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'access_clearance', 'parameter_value' => 'public'],
            ['parameter_title' => 'label_common_Public', 'parameter_sort_order' => 10]
        );
    }

    #[Test]
    public function admin_can_create_and_delete_a_custom_table_of_contents_entry(): void
    {
        $admin = User::factory()->webmaster()->create();
        $this->seedCoreParameters();

        $createResponse = $this->actingAs($admin)->postJson('/admin/table-of-contents', [
            'translation_code_key' => 'nav_custom_link_' . uniqid(),
            'destination_url' => '/custom-link-' . uniqid(),
            'display_location' => 'primary',
            'access_clearance' => 'public',
            'window_target' => '_self',
            'entry_sort_order' => 10,
            'is_visible' => true,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $entryId = (int) $createResponse->json('data.id');

        $this->assertDatabaseHas('table_of_contents', [
            'id' => $entryId,
            'display_location' => 'primary',
            'access_clearance' => 'public',
        ]);

        $this->actingAs($admin)
            ->deleteJson("/admin/table-of-contents/{$entryId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('table_of_contents', ['id' => $entryId]);
    }

    #[Test]
    public function table_of_contents_entry_update_enforces_optimistic_concurrency(): void
    {
        $admin = User::factory()->webmaster()->create();
        $this->seedCoreParameters();

        $entry = TableOfContent::create([
            'translation_code_key' => 'nav_concurrency_' . uniqid(),
            'destination_url' => '/concurrency-nav-' . uniqid(),
            'display_location' => 'primary',
            'access_clearance' => 'public',
            'window_target' => '_self',
            'entry_sort_order' => 10,
            'group_sort_order' => 0,
            'is_visible' => true,
        ]);

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/{$entry->id}", [
                'translation_code_key' => $entry->translation_code_key,
                'destination_url' => '/stale-url',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'window_target' => '_self',
                'entry_sort_order' => 10,
                'is_visible' => true,
                'expected_updated_at' => $entry->updated_at->copy()->subMinutes(5)->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/{$entry->id}", [
                'translation_code_key' => $entry->translation_code_key,
                'destination_url' => '/updated-concurrency-url',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'window_target' => '_self',
                'entry_sort_order' => 20,
                'is_visible' => true,
                'expected_updated_at' => $entry->updated_at->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('/updated-concurrency-url', $entry->fresh()->destination_url);
    }

    #[Test]
    public function table_of_contents_blocks_unsafe_uris_circular_loops_and_core_link_deletion(): void
    {
        $admin = User::factory()->webmaster()->create();
        $this->seedCoreParameters();

        // 1. Unsafe URI schemes must be rejected
        foreach (['javascript:alert(1)', 'JaVaScRiPt:void(0)', 'data:text/html,<script>alert(1)</script>'] as $unsafeUri) {
            $this->actingAs($admin)
                ->postJson('/admin/table-of-contents', [
                    'translation_code_key' => 'public_label_UnsafeTest',
                    'destination_url' => $unsafeUri,
                    'display_location' => 'primary',
                    'access_clearance' => 'public',
                    'window_target' => '_self',
                    'entry_sort_order' => 99,
                    'is_visible' => true,
                ])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error');
        }

        // 2. Core recovery links cannot be deleted or hidden
        $coreEntry = TableOfContent::firstOrCreate(
            ['destination_url' => '/admin/command-centre', 'display_location' => 'primary'],
            [
                'translation_code_key' => 'admin_label_CommandCentre',
                'access_clearance' => 'public',
                'window_target' => '_self',
                'entry_sort_order' => 10,
                'group_sort_order' => 0,
                'is_visible' => true,
            ]
        );

        $this->actingAs($admin)
            ->deleteJson("/admin/table-of-contents/{$coreEntry->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/{$coreEntry->id}", [
                'translation_code_key' => 'admin_label_CommandCentre',
                'destination_url' => '/admin/command-centre',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'window_target' => '_self',
                'entry_sort_order' => 10,
                'is_visible' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 3. Circular parent loops (A -> B -> A) must be blocked
        $entryA = TableOfContent::create([
            'translation_code_key' => 'public_label_CycleA',
            'destination_url' => '/cycle-a',
            'display_location' => 'primary',
            'access_clearance' => 'public',
            'window_target' => '_self',
            'entry_sort_order' => 50,
            'group_sort_order' => 0,
            'is_visible' => true,
        ]);

        $entryB = TableOfContent::create([
            'parent_entry_id' => $entryA->id,
            'translation_code_key' => 'public_label_CycleB',
            'destination_url' => '/cycle-b',
            'display_location' => 'primary',
            'access_clearance' => 'public',
            'window_target' => '_self',
            'entry_sort_order' => 51,
            'group_sort_order' => 0,
            'is_visible' => true,
        ]);

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/{$entryA->id}", [
                'parent_entry_id' => $entryB->id,
                'translation_code_key' => 'public_label_CycleA',
                'destination_url' => '/cycle-a',
                'display_location' => 'primary',
                'access_clearance' => 'public',
                'window_target' => '_self',
                'entry_sort_order' => 50,
                'is_visible' => true,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_table_of_contents(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->postJson('/admin/table-of-contents', [
                'translation_code_key' => 'nav_blocked',
                'destination_url' => '/blocked',
                'display_location' => 'primary',
                'access_clearance' => 'public',
            ])
            ->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson('/admin/table-of-contents', [
            'translation_code_key' => 'nav_guest',
            'destination_url' => '/guest',
        ])->assertUnauthorized();
    }
}