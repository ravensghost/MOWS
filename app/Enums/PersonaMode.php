<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Canonical classification of a Persona record (Primary, Secondary, or Non-Player).
 */
enum PersonaMode: string
{
    case PC = 'PC';
    case SC = 'SC';
    case NPC = 'NPC';
}
