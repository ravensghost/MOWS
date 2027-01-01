<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Default initial visibility behaviour for collapsible accordions and tabbed sections.
 */
enum TabDefaultState: string
{
    case Default = 'default';
    case Open = 'open';
    case Closed = 'closed';
    case Remember = 'remember';
}
