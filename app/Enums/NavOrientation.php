<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Primary navigation bar layout orientation inside the 7-slot grid shell.
 */
enum NavOrientation: string
{
    case Horizontal = 'horizontal';
    case Vertical = 'vertical';
    case Dock = 'dock';
}
