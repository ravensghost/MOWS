<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Canonical text direction enum for bidirectional locale rendering (LTR / RTL).
 */
enum TextDirection: string
{
    case Ltr = 'ltr';
    case Rtl = 'rtl';

    public function isRtl(): bool
    {
        return $this === self::Rtl;
    }
}
