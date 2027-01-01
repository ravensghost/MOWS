<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Rendering strategy used by a Grid Module inside the 12-column layout engine.
 */
enum ModuleRenderMode: string
{
    case Blade = 'blade';
    case Declarative = 'declarative';
}
