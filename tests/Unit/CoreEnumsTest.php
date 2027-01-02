<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ContainerWidth;
use App\Enums\DockEdge;
use App\Enums\DrawerButtonPosition;
use App\Enums\DrawerEdge;
use App\Enums\MediaCreditStatus;
use App\Enums\MobileNavMode;
use App\Enums\ModerationAction;
use App\Enums\ModuleRenderMode;
use App\Enums\NavOrientation;
use App\Enums\TabDefaultState;
use App\Enums\TextDirection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CoreEnumsTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function all_core_backed_enums_expose_expected_values(): void
    {
        $this->assertSame(['user_provided', 'preset_auto', 'ai_verified', 'uncredited_error'], array_column(MediaCreditStatus::cases(), 'value'));
        $this->assertSame(['default', 'open', 'closed', 'remember'], array_column(TabDefaultState::cases(), 'value'));
        $this->assertSame(['mark_reviewing', 'dismiss', 'quarantine', 'delete_content', 'lock_persona', 'mute_user', 'suspend_user'], array_column(ModerationAction::cases(), 'value'));
        $this->assertSame(['horizontal', 'vertical', 'dock'], array_column(NavOrientation::cases(), 'value'));
        $this->assertSame(['left', 'right'], array_column(DockEdge::cases(), 'value'));
        $this->assertSame(['start', 'end'], array_column(DrawerButtonPosition::cases(), 'value'));
        $this->assertSame(['left', 'right', 'top', 'bottom'], array_column(DrawerEdge::cases(), 'value'));
        $this->assertSame(['drawer', 'bottom_bar'], array_column(MobileNavMode::cases(), 'value'));
        $this->assertSame(['default', 'full', 'boxed'], array_column(ContainerWidth::cases(), 'value'));
        $this->assertSame(['blade', 'declarative'], array_column(ModuleRenderMode::cases(), 'value'));
        $this->assertSame(['ltr', 'rtl'], array_column(TextDirection::cases(), 'value'));
        $this->assertTrue(TextDirection::Rtl->isRtl());
        $this->assertFalse(TextDirection::Ltr->isRtl());
    }

    #[Test]
    public function laravel_enum_validation_rule_accepts_valid_and_rejects_invalid_values(): void
    {
        $valid = Validator::make(['render_mode' => 'declarative'], [
            'render_mode' => [Rule::enum(ModuleRenderMode::class)],
        ]);
        $invalid = Validator::make(['render_mode' => 'legacy_unknown'], [
            'render_mode' => [Rule::enum(ModuleRenderMode::class)],
        ]);

        $this->assertTrue($valid->passes());
        $this->assertTrue($invalid->fails());
    }
}
