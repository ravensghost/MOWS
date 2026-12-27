<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Events\IpBanned;
use App\Events\UserBanned;
use App\Models\User;
use App\Rules\HexColourWithAlpha;
use App\Rules\LsvTierBounds;
use App\Rules\SafeRouteSlug;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for shared validation rules, extensible protected user attributes,
 * and standard Core ban events.
 */
class CoreRulesAndEventsTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function user_is_protected_attribute_key_blocks_core_sys_and_secret_prefixes(): void
    {
        $this->assertTrue(User::isProtectedAttributeKey('emergency_webmaster_bypass'));
        $this->assertTrue(User::isProtectedAttributeKey('sys_internal_flag'));
        $this->assertTrue(User::isProtectedAttributeKey('secret_byok_token'));
        $this->assertFalse(User::isProtectedAttributeKey('selected_skin'));
    }

    #[Test]
    public function shared_validation_rules_accept_valid_inputs_and_reject_invalid_ones(): void
    {
        $this->assertFalse(Validator::make(['c' => '#3B82F6FF'], ['c' => [new HexColourWithAlpha]])->fails());
        $this->assertTrue(Validator::make(['c' => 'rgb(0,0,0)'], ['c' => [new HexColourWithAlpha]])->fails());

        $this->assertFalse(Validator::make(['s' => 'story_library-v2'], ['s' => [new SafeRouteSlug]])->fails());
        $this->assertTrue(Validator::make(['s' => '../etc/passwd'], ['s' => [new SafeRouteSlug]])->fails());

        $this->assertFalse(Validator::make(['t' => 3], ['t' => [new LsvTierBounds]])->fails());
        $this->assertTrue(Validator::make(['t' => 4], ['t' => [new LsvTierBounds]])->fails());
    }

    #[Test]
    public function ban_events_dispatch_cleanly(): void
    {
        Event::fake([UserBanned::class, IpBanned::class]);

        $user = new User(['name' => 'Test Member']);
        UserBanned::dispatch($user, null, 'Spam');
        IpBanned::dispatch('203.0.113.10', null, 'Abuse');

        Event::assertDispatched(UserBanned::class);
        Event::assertDispatched(IpBanned::class);
    }
}
