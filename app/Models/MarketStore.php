<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;


class MarketStore extends Model
{
    protected $guarded = [];
    protected $casts = ['active' => 'boolean'];
}
