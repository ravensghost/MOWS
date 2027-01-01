<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Viewport edge from which the off-canvas Context Drawer slides open.
 */
enum DrawerEdge: string
{
    case Left = 'left';
    case Right = 'right';
    case Top = 'top';
    case Bottom = 'bottom';
}
