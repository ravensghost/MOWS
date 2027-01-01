<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Attribution verification states for uploaded, preset, or AI-assisted media credits.
 */
enum MediaCreditStatus: string
{
    case UserProvided = 'user_provided';
    case PresetAuto = 'preset_auto';
    case AiVerified = 'ai_verified';
    case UncreditedError = 'uncredited_error';
}
