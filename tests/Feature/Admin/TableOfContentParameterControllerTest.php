<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\TableOfContentParameter;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\TableOfContentParameterController (currently hosted on
 * TableOfContentsController::*Parameter) <-> resources/views/admin/table_of_content_parameters.blade.php,
 * covering parameter listing & CRUD, optimistic concurrency (409), codeless-first core parameter
 * guardrails, and 401/403/422 clearance boundaries.
 */
class TableOfContentParameterControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_view_create_and_delete_a_custom_table_of_content_parameter(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/table-of-contents/options')
            ->assertOk();

        $value = 'Custom Group ' . uniqid();

        $createResponse = $this->actingAs($admin)->postJson('/admin/table-of-contents/options', [
            'parameter_mode' => 'group',
            'parameter_value' => $value,
            'parameter_title' => 'label_TableOfContents_CustomGroup',
            'parameter_sort_order' => 80,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $parameterId = (int) $createResponse->json('data.id');

        $this->assertDatabaseHas('table_of_content_parameters', [
            'id' => $parameterId,
            'parameter_mode' => 'group',
            'parameter_value' => $value,
            'parameter_title' => 'label_TableOfContents_CustomGroup',
        ]);

        $this->actingAs($admin)
            ->deleteJson("/admin/table-of-contents/options/{$parameterId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('table_of_content_parameters', ['id' => $parameterId]);
    }

    #[Test]
    public function parameter_update_enforces_optimistic_concurrency(): void
    {
        $admin = User::factory()->webmaster()->create();

        $customParam = TableOfContentParameter::create([
            'parameter_mode' => 'group',
            'parameter_value' => 'Concurrency Group ' . uniqid(),
            'parameter_title' => 'label_concurrency_group',
            'parameter_sort_order' => 90,
        ]);

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/options/{$customParam->id}", [
                'parameter_mode' => 'group',
                'parameter_value' => 'Stale Value',
                'parameter_title' => 'label_stale',
                'parameter_sort_order' => 95,
                'expected_updated_at' => $customParam->updated_at->copy()->subMinutes(5)->toIso8601String(),
            ])
            ->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.conflict', true);

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/options/{$customParam->id}", [
                'parameter_mode' => 'group',
                'parameter_value' => 'Fresh Group Value',
                'parameter_title' => 'label_fresh',
                'parameter_sort_order' => 95,
                'expected_updated_at' => $customParam->updated_at->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('Fresh Group Value', $customParam->fresh()->parameter_value);
    }

    #[Test]
    public function core_table_of_content_parameters_cannot_be_deleted_or_renamed(): void
    {
        $admin = User::factory()->webmaster()->create();

        $locationParam = TableOfContentParameter::firstOrCreate(
            ['parameter_mode' => 'display_location', 'parameter_value' => 'primary'],
            ['parameter_title' => 'Primary Bar', 'parameter_sort_order' => 1]
        );

        $this->actingAs($admin)
            ->deleteJson("/admin/table-of-contents/options/{$locationParam->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/options/{$locationParam->id}", [
                'parameter_mode' => 'display_location',
                'parameter_value' => 'renamed_primary',
                'parameter_title' => 'Primary Bar',
                'parameter_sort_order' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Updating display title while keeping parameter_mode & parameter_value intact succeeds
        $this->actingAs($admin)
            ->putJson("/admin/table-of-contents/options/{$locationParam->id}", [
                'parameter_mode' => 'display_location',
                'parameter_value' => 'primary',
                'parameter_title' => 'Primary Navigation Bar',
                'parameter_sort_order' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    #[Test]
    public function store_rejects_invalid_payload_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->postJson('/admin/table-of-contents/options', [
                'parameter_mode' => '',
                'parameter_value' => '',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors([
                'parameter_mode',
                'parameter_value',
            ]);
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_table_of_content_parameters(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->get('/admin/table-of-contents/options')
            ->assertForbidden();

        $this->actingAs($member)
            ->postJson('/admin/table-of-contents/options', [
                'parameter_mode' => 'group',
                'parameter_value' => 'Blocked Group',
                'parameter_title' => 'label_blocked',
            ])
            ->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/table-of-contents/options')
            ->assertRedirect('/login');

        $this->postJson('/admin/table-of-contents/options', [
            'parameter_mode' => 'group',
            'parameter_value' => 'Guest Group',
            'parameter_title' => 'label_guest',
        ])->assertUnauthorized();
    }
}