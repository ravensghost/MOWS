<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Operational routing mode for an AI modality channel.
 */
enum AiChannelMode: string
{
    case Off = 'off';
    case Local = 'local';
    case Cloud = 'cloud';
}
