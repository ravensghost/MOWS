<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for App\Models\Traits\HasNormalisedAttributes verified via App\Models\User,
 * covering staged mass-assignment flushes, type normalisation, batch writes, removal,
 * and protected security key enforcement.
 */
class HasNormalisedAttributesTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function staged_attributes_via_create_and_mutators_flush_cleanly_on_save(): void
    {
        $user = User::factory()->create([
            'selected_skin' => 'starfleet_dark',
            'lexicon_version' => 'gb',
            'is_on_loa' => true,
            'loa_return_date' => Carbon::parse('2027-01-15'),
            'twitter_handle' => 'ravensblast',
        ]);

        $this->assertDatabaseHas('user_attributes', [
            'user_id' => $user->id,
            'attribute_key' => 'selected_skin',
            'attribute_value' => 'starfleet_dark',
        ]);
        $this->assertDatabaseHas('user_attributes', [
            'user_id' => $user->id,
            'attribute_key' => 'is_on_loa',
            'attribute_value' => '1',
        ]);

        $fresh = User::findOrFail($user->id);
        $this->assertSame('starfleet_dark', $fresh->selected_skin);
        $this->assertTrue($fresh->is_on_loa);
        $this->assertSame('2027-01-15', $fresh->loa_return_date?->toDateString());
        $this->assertSame('ravensblast', $fresh->twitter_handle);
    }

    #[Test]
    public function set_attr_set_attrs_and_remove_attr_keep_database_and_memory_relation_in_sync(): void
    {
        $user = User::factory()->create();

        $user->setAttrs([
            'selected_skin' => 'lcars',
            'content_shield_bypass' => true,
            'custom_pref' => 'compact',
        ]);

        $this->assertSame('lcars', $user->getAttr('selected_skin'));
        $this->assertSame('1', $user->getAttr('content_shield_bypass'));
        $this->assertSame('compact', $user->getAttr('custom_pref'));

        $attrs = $user->getAttrsArray();
        $this->assertSame('lcars', $attrs['selected_skin']);
        $this->assertSame('compact', $attrs['custom_pref']);

        $user->removeAttr('custom_pref');
        $this->assertSame('fallback', $user->getAttr('custom_pref', 'fallback'));
        $this->assertDatabaseMissing('user_attributes', [
            'user_id' => $user->id,
            'attribute_key' => 'custom_pref',
        ]);
    }

    #[Test]
    public function protected_keys_are_blocked_from_public_writers_and_filtered_when_requested(): void
    {
        $user = User::factory()->create();

        // Public writers must ignore protected Core keys and reserved prefixes
        $user->setAttr('emergency_webmaster_bypass', '1');
        $user->setAttr('sys_internal_flag', 'hacked');
        $user->setAttr('secret_byok_key', 'sk-123');

        $this->assertNull($user->getAttr('emergency_webmaster_bypass'));
        $this->assertNull($user->getAttr('sys_internal_flag'));
        $this->assertNull($user->getAttr('secret_byok_key'));

        // Internal protected writers continue to work cleanly
        $user->markForcePasswordChange();
        $this->assertTrue($user->requiresPasswordChange());

        // Protected keys cannot be removed via removeAttr()
        $user->removeAttr('force_password_change');
        $this->assertTrue($user->requiresPasswordChange());

        // excludeProtected filters protected keys from getAttrsArray()
        $user->setAttr('selected_skin', 'default');
        $publicAttrs = $user->getAttrsArray(excludeProtected: true);
        $this->assertArrayHasKey('selected_skin', $publicAttrs);
        $this->assertArrayNotHasKey('force_password_change', $publicAttrs);
    }
}
