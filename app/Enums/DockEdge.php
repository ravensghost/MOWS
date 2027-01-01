<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Screen edge where the vertical Side Dock navigation anchors on desktop viewports.
 */
enum DockEdge: string
{
    case Left = 'left';
    case Right = 'right';
}
