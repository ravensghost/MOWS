<?php

// === app/Models/PublicationState.php ===

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PublicationState extends Model
{
    protected $table = 'publication_states';

    protected $fillable = [
        'state_title',
        'state_token',
        'state_sort_order',
    ];

    protected $casts = [
        'state_sort_order' => 'integer',
    ];

    public function volumes(): HasMany
    {
        return $this->hasMany(Volume::class, 'publication_state_id');
    }
}
