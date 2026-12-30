<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\EncyclopediaCodex;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\EncyclopediaCodexController
 * <-> resources/views/admin/encyclopedia_codex.blade.php,
 * covering article creation & slug generation, debounced AJAX auto-saving,
 * published-article canon buffer isolation, shared edit-lock heartbeats,
 * and 401/403/422/423 clearance and validation guards.
 */
class EncyclopediaCodexControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    // =========================================================================
    // ARTICLE CREATION, SLUG GENERATION & CLEARANCE
    // =========================================================================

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

    #[Test]
    public function standard_user_and_guest_cannot_create_an_encyclopedia_article(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/admin/encyclopedia-codex', [
            'article_title' => 'Unauthorised Entry',
            'article_category' => 'Operations',
            'article_text' => '<p>Should be blocked.</p>',
            'is_visible' => true,
        ])->assertForbidden();

        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson('/admin/encyclopedia-codex', [
            'article_title' => 'Guest Entry',
            'article_category' => 'Operations',
            'article_text' => '<p>Should be blocked.</p>',
        ])->assertUnauthorized();
    }

    // =========================================================================
    // DEBOUNCED AUTO-SAVE, CANON BUFFER & EDIT-LOCK HEARTBEATS
    // =========================================================================

    #[Test]
    public function new_codex_autosave_waits_for_title_then_creates_unpublished_draft_with_lock(): void
    {
        $editor = User::factory()->webmaster()->create();

        // 1. Without a title, auto-save defers without inserting a row
        $this->actingAs($editor)
            ->postJson('/admin/encyclopedia-codex/autosave', [
                'article_title' => '',
                'article_category' => 'Technology',
                'article_text' => '<p>Early notes before naming the entry.</p>',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.mode', 'waiting_for_title')
            ->assertJsonPath('data.id', null);

        $this->assertDatabaseMissing('encyclopedia_codex', [
            'article_text' => '<p>Early notes before naming the entry.</p>',
        ]);

        // 2. Once titled, auto-save creates an unpublished draft and acquires the edit lock
        $response = $this->actingAs($editor)
            ->postJson('/admin/encyclopedia-codex/autosave', [
                'article_title' => 'Subspace Relay Array',
                'article_category' => 'Technology',
                'article_text' => '<p>Draft technical specification.</p><script>alert(1)</script>',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.mode', 'draft_saved')
            ->assertJsonPath('data.edit_lock.is_locked', true)
            ->assertJsonPath('data.edit_lock.locked_by_user_id', $editor->id);

        $draftId = (int) $response->json('data.id');
        $draft = EncyclopediaCodex::findOrFail($draftId);

        $this->assertFalse($draft->is_visible);
        $this->assertSame('Subspace Relay Array', $draft->article_title);
        $this->assertSame($editor->id, (int) $draft->locked_by_user_id);
        $this->assertStringNotContainsString('<script>', (string) $draft->article_text);
    }

    #[Test]
    public function unpublished_codex_draft_autosave_updates_row_directly_and_refreshes_lock_heartbeat(): void
    {
        $editor = User::factory()->webmaster()->create();

        $draft = EncyclopediaCodex::create([
            'article_title' => 'Unfinished Sector Chart',
            'article_url' => 'unfinished-sector-chart',
            'article_category' => 'Locations',
            'article_text' => '<p>Initial draft body.</p>',
            'is_visible' => false,
            'created_by_user_id' => $editor->id,
            'locked_by_user_id' => $editor->id,
            'locked_at' => now()->subMinutes(5),
        ]);

        $previousLockedAt = $draft->locked_at->copy();

        $this->actingAs($editor)
            ->postJson("/admin/encyclopedia-codex/{$draft->id}/autosave", [
                'article_title' => 'Unfinished Sector Chart (Rev 2)',
                'article_category' => 'Locations',
                'article_text' => '<p>Expanded draft body.</p>',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.mode', 'draft_saved')
            ->assertJsonPath('data.id', $draft->id);

        $draft->refresh();

        $this->assertFalse($draft->is_visible);
        $this->assertSame('Unfinished Sector Chart (Rev 2)', $draft->article_title);
        $this->assertStringContainsString('Expanded draft body.', (string) $draft->article_text);
        $this->assertTrue($draft->locked_at->greaterThan($previousLockedAt));
    }

    #[Test]
    public function published_codex_article_buffers_autosaves_without_overwriting_live_canon_until_explicit_update(): void
    {
        $editor = User::factory()->webmaster()->create();

        $article = EncyclopediaCodex::create([
            'article_title' => 'Orbital Dockyard Alpha',
            'article_url' => 'orbital-dockyard-alpha',
            'article_category' => 'Locations',
            'article_text' => '<p>Original published canon.</p>',
            'is_visible' => true,
            'created_by_user_id' => $editor->id,
        ]);

        // 1. Auto-save on a published article buffers in cache without mutating the database
        $this->actingAs($editor)
            ->postJson("/admin/encyclopedia-codex/{$article->id}/autosave", [
                'article_title' => 'Orbital Dockyard Alpha (Work In Progress)',
                'article_category' => 'Locations',
                'article_text' => '<p>Unpublished buffered edits.</p>',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.mode', 'buffered')
            ->assertJsonPath('data.buffer.article_title', 'Orbital Dockyard Alpha (Work In Progress)');

        $article->refresh();
        $this->assertSame('Orbital Dockyard Alpha', $article->article_title);
        $this->assertSame('<p>Original published canon.</p>', $article->article_text);
        $this->assertTrue($article->is_visible);

        // 2. Buffer endpoint returns the saved snapshot for recovery
        $this->actingAs($editor)
            ->getJson("/admin/encyclopedia-codex/{$article->id}/autosave-buffer")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.has_buffer', true)
            ->assertJsonPath('data.buffer.article_title', 'Orbital Dockyard Alpha (Work In Progress)');

        // 3. Explicit Update commits canon, clears the buffer, and releases the edit lock
        $this->actingAs($editor)
            ->putJson("/admin/encyclopedia-codex/{$article->id}", [
                'article_title' => 'Orbital Dockyard Alpha (Revised)',
                'article_category' => 'Locations',
                'article_text' => '<p>Published revised canon.</p>',
                'is_visible' => true,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $article->refresh();
        $this->assertSame('Orbital Dockyard Alpha (Revised)', $article->article_title);
        $this->assertStringContainsString('Published revised canon.', (string) $article->article_text);
        $this->assertNull($article->locked_by_user_id);

        $this->actingAs($editor)
            ->getJson("/admin/encyclopedia-codex/{$article->id}/autosave-buffer")
            ->assertOk()
            ->assertJsonPath('data.has_buffer', false);
    }

    #[Test]
    public function editor_can_discard_buffered_autosave_explicitly(): void
    {
        $editor = User::factory()->webmaster()->create();

        $article = EncyclopediaCodex::create([
            'article_title' => 'Treaty of Sector Four',
            'article_url' => 'treaty-of-sector-four',
            'article_category' => 'History',
            'article_text' => '<p>Published historical text.</p>',
            'is_visible' => true,
            'created_by_user_id' => $editor->id,
        ]);

        $this->actingAs($editor)
            ->postJson("/admin/encyclopedia-codex/{$article->id}/autosave", [
                'article_title' => 'Treaty of Sector Four',
                'article_category' => 'History',
                'article_text' => '<p>Buffered note to discard.</p>',
            ])
            ->assertOk()
            ->assertJsonPath('data.mode', 'buffered');

        $this->actingAs($editor)
            ->deleteJson("/admin/encyclopedia-codex/{$article->id}/autosave-buffer")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.has_buffer', false);

        $this->actingAs($editor)
            ->getJson("/admin/encyclopedia-codex/{$article->id}/autosave-buffer")
            ->assertOk()
            ->assertJsonPath('data.has_buffer', false);
    }

    #[Test]
    public function codex_autosave_returns_423_when_locked_by_another_editor_and_enforces_validation_and_clearance(): void
    {
        // Guest (401) is blocked before any actingAs() session is attached
        $this->postJson('/admin/encyclopedia-codex/autosave', [
            'article_title' => 'Blocked',
            'article_text' => '<p>Blocked</p>',
        ])->assertUnauthorized();

        $editorOne = User::factory()->webmaster()->create();
        $editorTwo = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create();

        $article = EncyclopediaCodex::create([
            'article_title' => 'Hyperdrive Core',
            'article_url' => 'hyperdrive-core',
            'article_category' => 'Technology',
            'article_text' => '<p>Locked draft.</p>',
            'is_visible' => false,
            'created_by_user_id' => $editorOne->id,
            'locked_by_user_id' => $editorOne->id,
            'locked_at' => now(),
        ]);

        // Active lock by another editor returns HTTP 423 and preserves draft
        $this->actingAs($editorTwo)
            ->postJson("/admin/encyclopedia-codex/{$article->id}/autosave", [
                'article_title' => 'Hyperdrive Core',
                'article_category' => 'Technology',
                'article_text' => '<p>Conflicting edit.</p>',
            ])
            ->assertStatus(423)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.locked_by_user_id', $editorOne->id);

        $article->refresh();
        $this->assertSame('<p>Locked draft.</p>', $article->article_text);

        // Validation failure returns canonical 422 envelope
        $this->actingAs($editorOne)
            ->postJson('/admin/encyclopedia-codex/autosave', [
                'article_title' => 'Missing Body',
                'article_text' => '',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['article_text']);

        // Standard member (403) is blocked
        $this->actingAs($member)
            ->postJson('/admin/encyclopedia-codex/autosave', [
                'article_title' => 'Blocked',
                'article_text' => '<p>Blocked</p>',
            ])
            ->assertForbidden();
    }
}
