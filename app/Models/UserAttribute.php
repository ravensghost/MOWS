<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAttribute extends Model
{
    protected $table = 'user_attributes';

    protected $fillable = [
        'user_id',
        'attribute_key',
        'attribute_value',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
