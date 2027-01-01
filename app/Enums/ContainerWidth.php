<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Outer content container width mode for database-driven Books.
 */
enum ContainerWidth: string
{
    case Default = 'default';
    case Full = 'full';
    case Boxed = 'boxed';
}
