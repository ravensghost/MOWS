<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\AiChannelMode;
use App\Enums\ContainerWidth;
use App\Enums\DockEdge;
use App\Enums\DrawerButtonPosition;
use App\Enums\DrawerEdge;
use App\Enums\FolioStatus;
use App\Enums\MediaCreditStatus;
use App\Enums\MobileNavMode;
use App\Enums\ModerationAction;
use App\Enums\ModuleRenderMode;
use App\Enums\NavOrientation;
use App\Enums\PersonaMode;
use App\Enums\TabDefaultState;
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
        $this->assertSame(['off', 'local', 'cloud'], array_column(AiChannelMode::cases(), 'value'));
        $this->assertSame(['draft', 'pending_approval', 'published'], array_column(FolioStatus::cases(), 'value'));
        $this->assertSame(['PC', 'SC', 'NPC'], array_column(PersonaMode::cases(), 'value'));
        $this->assertSame(['blade', 'declarative'], array_column(ModuleRenderMode::cases(), 'value'));
    }

    #[Test]
    public function laravel_enum_validation_rule_accepts_valid_and_rejects_invalid_values(): void
    {
        $valid = Validator::make(['status' => 'published'], [
            'status' => [Rule::enum(FolioStatus::class)],
        ]);
        $invalid = Validator::make(['status' => 'archived_unknown'], [
            'status' => [Rule::enum(FolioStatus::class)],
        ]);

        $this->assertTrue($valid->passes());
        $this->assertTrue($invalid->fails());
    }
}
