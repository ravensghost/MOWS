<?php

namespace Tests\Feature;

use App\Models\EncyclopediaCodex;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Feature tests for EncyclopediaCodex article creation, slug generation,
 * validation, and manage_wiki access clearance guards.
 */
class EncyclopediaCodexManagementTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function authorised_editor_can_create_an_encyclopedia_article(): void
    {
        $admin = User::factory()->webmaster()->create();
        $admin->givePermissionTo(Permission::firstOrCreate([
            'name' => 'manage_wiki',
            'guard_name' => 'web',
        ]));

        $response = $this->actingAs($admin)->postJson('/admin/encyclopedia-codex', [
            'article_title' => 'Fleet Operations Manual',
            'article_category' => 'Operations',
            'article_text' => '<p>Standard operating procedures for all personnel.</p>',
            'is_visible' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.article_url', 'fleet-operations-manual');

        $this->assertDatabaseHas('encyclopedia_codex', [
            'article_url' => 'fleet-operations-manual',
            'article_title' => 'Fleet Operations Manual',
            'article_category' => 'Operations',
        ]);
        $this->assertSame(
            '<p>Standard operating procedures for all personnel.</p>',
            EncyclopediaCodex::where('article_url', 'fleet-operations-manual')->value('article_text')
        );
    }

    #[Test]
    public function standard_user_cannot_create_an_encyclopedia_article(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/admin/encyclopedia-codex', [
            'article_title' => 'Unauthorised Entry',
            'article_category' => 'Operations',
            'article_text' => '<p>Should be blocked.</p>',
            'is_visible' => true,
        ])->assertForbidden();
    }

    #[Test]
    public function guest_cannot_create_an_encyclopedia_article(): void
    {
        $this->postJson('/admin/encyclopedia-codex', [
            'article_title' => 'Guest Entry',
            'article_category' => 'Operations',
            'article_text' => '<p>Should be blocked.</p>',
        ])->assertUnauthorized();
    }

    #[Test]
    public function encyclopedia_article_creation_requires_a_title(): void
    {
        $admin = User::factory()->webmaster()->create();
        $admin->givePermissionTo(Permission::firstOrCreate([
            'name' => 'manage_wiki',
            'guard_name' => 'web',
        ]));

        $this->actingAs($admin)->postJson('/admin/encyclopedia-codex', [
            'article_category' => 'Operations',
            'article_text' => '<p>Missing title payload.</p>',
        ])->assertStatus(422);
    }
}
