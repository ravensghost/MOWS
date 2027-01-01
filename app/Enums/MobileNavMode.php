<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Navigation presentation mode on narrow/mobile viewports.
 */
enum MobileNavMode: string
{
    case Drawer = 'drawer';
    case BottomBar = 'bottom_bar';
}
