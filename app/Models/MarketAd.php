<?php 

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketAd extends Model
{
    protected $guarded = [];
    protected $casts = [
        'states'    => 'array',
        'lgas'      => 'array',
        'starts_at' => 'datetime',
        'ends_at'   => 'datetime',
    ];
}