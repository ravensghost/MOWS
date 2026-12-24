<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Metadata;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\MetadataController
 * <-> resources/views/admin/metadata.blade.php,
 * covering custom Metadata form CRUD, application field CRUD (including
 * service_record group normalisation), 422 validation guards, and 401/403 clearance boundaries.
 */
class MetadataControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_can_view_create_update_and_delete_a_custom_metadata_form(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->get('/admin/metadata')
            ->assertOk();

        // 1. Create custom metadata form
        $createResponse = $this->actingAs($admin)->postJson('/admin/metadata', [
            'metadata_title' => 'Transfer Request Form',
            'is_visible' => true,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $formId = (int) $createResponse->json('data.id');

        $this->assertDatabaseHas('metadata', [
            'id' => $formId,
            'metadata_title' => 'Transfer Request Form',
            'metadata_mode' => 'custom_form',
            'meta_mode' => 'form',
            'is_visible' => 1,
        ]);

        // 2. Update custom metadata form
        $this->actingAs($admin)->putJson("/admin/metadata/{$formId}", [
            'metadata_title' => 'Updated Transfer Request Form',
            'is_visible' => false,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('metadata', [
            'id' => $formId,
            'metadata_title' => 'Updated Transfer Request Form',
            'is_visible' => 0,
        ]);

        // 3. Delete custom metadata form
        $this->actingAs($admin)->deleteJson("/admin/metadata/{$formId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('metadata', ['id' => $formId]);
    }

    #[Test]
    public function admin_can_create_update_and_delete_a_metadata_field(): void
    {
        $admin = User::factory()->webmaster()->create();

        // 1. Create application field
        $createResponse = $this->actingAs($admin)->postJson('/admin/metadata/fields', [
            'metadata_title' => 'Homeworld',
            'metadata_mode' => 'text',
            'metadata_sort_order' => 15,
            'is_required' => true,
            'is_visible' => true,
        ]);

        $createResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $fieldId = (int) $createResponse->json('data.id');

        $this->assertDatabaseHas('metadata', [
            'id' => $fieldId,
            'metadata_title' => 'Homeworld',
            'metadata_mode' => 'text',
            'meta_mode' => 'application',
            'metadata_sort_order' => 15,
            'is_required' => 1,
            'is_visible' => 1,
        ]);

        // 2. Update to service_record mode with grouped payloads
        $this->actingAs($admin)->putJson("/admin/metadata/fields/{$fieldId}", [
            'metadata_title' => 'Career Highlights',
            'metadata_mode' => 'service_record',
            'service_record_groups' => ['promotion', 'commendation'],
            'metadata_sort_order' => 20,
            'is_required' => false,
            'is_visible' => true,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $field = Metadata::findOrFail($fieldId);
        $decodedPayloads = is_array($field->metadata_payloads)
            ? $field->metadata_payloads
            : json_decode((string) $field->metadata_payloads, true);

        $this->assertSame('Career Highlights', $field->metadata_title);
        $this->assertSame('service_record', $field->metadata_mode);
        $this->assertSame(['promotion', 'commendation'], $decodedPayloads);

        // 3. Delete application field
        $this->actingAs($admin)->deleteJson("/admin/metadata/fields/{$fieldId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('metadata', ['id' => $fieldId]);
    }

    #[Test]
    public function store_form_and_store_field_reject_invalid_payloads_with_422(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)->postJson('/admin/metadata', [
            'metadata_title' => '',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['metadata_title']);

        $this->actingAs($admin)->postJson('/admin/metadata/fields', [
            'metadata_title' => '',
            'metadata_mode' => '',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['metadata_title', 'metadata_mode']);
    }

    #[Test]
    public function standard_user_and_guest_cannot_manage_metadata_forms_or_fields(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->get('/admin/metadata')
            ->assertForbidden();

        $this->actingAs($member)->postJson('/admin/metadata', [
            'metadata_title' => 'Unauthorised Form',
            'is_visible' => true,
        ])->assertForbidden();

        $this->actingAs($member)->postJson('/admin/metadata/fields', [
            'metadata_title' => 'Unauthorised Field',
            'metadata_mode' => 'text',
        ])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/metadata')
            ->assertRedirect('/login');

        $this->postJson('/admin/metadata', [
            'metadata_title' => 'Guest Form',
            'is_visible' => true,
        ])->assertUnauthorized();

        $this->postJson('/admin/metadata/fields', [
            'metadata_title' => 'Guest Field',
            'metadata_mode' => 'text',
        ])->assertUnauthorized();
    }
}
