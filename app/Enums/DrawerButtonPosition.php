<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Horizontal alignment of the off-canvas Context Drawer toggle button.
 */
enum DrawerButtonPosition: string
{
    case Start = 'start';
    case End = 'end';
}
