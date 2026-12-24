<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stores key-value global site configuration tokens and payloads.
 */
class Configuration extends Model
{
    protected $table = 'configurations';

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
