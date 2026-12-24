<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for Module discovery, @WidgetManifest schema synchronisation,
 * and access clearance guards on /admin/modules/sync.
 */
class ModuleManagementTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function admin_can_sync_modules(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)->postJson('/admin/modules/sync');

        $response->assertOk()
            ->assertJson([
                'status' => 'success',
            ]);
    }

    #[Test]
    public function standard_user_cannot_sync_modules(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/admin/modules/sync')
            ->assertForbidden();
    }

    #[Test]
    public function guest_cannot_sync_modules(): void
    {
        $this->postJson('/admin/modules/sync')
            ->assertUnauthorized();
    }

    #[Test]
    public function module_sync_executes_declared_schema_changes_safely(): void
    {
        $admin = User::factory()->webmaster()->create();
        $tempWidgetFile = resource_path('views/modules/_test_schema_sync_widget.blade.php');
        $testTableName = 'widget_test_auto_sync_items';

        Schema::dropIfExists($testTableName);

        $manifestContent = <<<'BLADE'
{{--
@WidgetManifest({
    "name": "Test Schema Sync Widget",
    "fields": {
        "title": {
            "type": "text",
            "label": "Widget Title",
            "default": "Sync Test"
        }
    },
    "schema": {
        "tables": {
            "widget_test_auto_sync_items": {
                "columns": {
                    "item_title": { "type": "string", "length": 150, "nullable": false },
                    "display_count": { "type": "integer", "default": 0 },
                    "is_visible": { "type": "boolean", "default": true }
                },
                "timestamps": true
            }
        }
    }
})
--}}
<div class="widget-test-sync"></div>
BLADE;

        try {
            File::put($tempWidgetFile, $manifestContent);

            // First sync: creates the declared table and columns.
            $response = $this->actingAs($admin)->postJson('/admin/modules/sync');

            $response->assertOk()
                ->assertJson([
                    'status' => 'success',
                ]);

            $this->assertTrue(Schema::hasTable($testTableName));
            $this->assertTrue(Schema::hasColumn($testTableName, 'item_title'));
            $this->assertTrue(Schema::hasColumn($testTableName, 'display_count'));
            $this->assertTrue(Schema::hasColumn($testTableName, 'is_visible'));
            $this->assertContains($testTableName, $response->json('data.schema_changes.tables_created'));

            // Second sync: applies an 'alter' column addition idempotently.
            $updatedManifestContent = <<<'BLADE'
{{--
@WidgetManifest({
    "name": "Test Schema Sync Widget",
    "fields": {
        "title": {
            "type": "text",
            "label": "Widget Title",
            "default": "Sync Test"
        }
    },
    "schema": {
        "tables": {
            "widget_test_auto_sync_items": {
                "columns": {
                    "item_title": { "type": "string", "length": 150, "nullable": false },
                    "display_count": { "type": "integer", "default": 0 },
                    "is_visible": { "type": "boolean", "default": true }
                },
                "timestamps": true
            }
        },
        "alter": {
            "widget_test_auto_sync_items": {
                "extra_notes": { "type": "text", "nullable": true }
            }
        }
    }
})
--}}
<div class="widget-test-sync"></div>
BLADE;

            File::put($tempWidgetFile, $updatedManifestContent);

            $secondResponse = $this->actingAs($admin)->postJson('/admin/modules/sync');

            $secondResponse->assertOk();
            $this->assertTrue(Schema::hasColumn($testTableName, 'extra_notes'));
            $this->assertContains("{$testTableName}.extra_notes", $secondResponse->json('data.schema_changes.columns_added'));
        } finally {
            if (File::exists($tempWidgetFile)) {
                File::delete($tempWidgetFile);
            }
            Schema::dropIfExists($testTableName);
            Module::where('module_token', '_test_schema_sync_widget')->delete();
        }
    }
}
