<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * "blocker" blocked "blocked". One row per pair.
 * (Not the same thing as contacts.is_blocked, which is used for statuses.)
 */
class Block extends Model
{
    protected $table = 'blocks';

    protected $fillable = [
        'blocker_id',
        'blocked_id',
    ];

    /** True when blocker has blocked blocked. */
    public static function between(int $blockerId, int $blockedId): bool
    {
        return static::where('blocker_id', $blockerId)
            ->where('blocked_id', $blockedId)
            ->exists();
    }

    /** True when EITHER of the two blocked the other. */
    public static function either(int $a, int $b): bool
    {
        return static::where(function ($q) use ($a, $b) {
            $q->where('blocker_id', $a)->where('blocked_id', $b);
        })->orWhere(function ($q) use ($a, $b) {
            $q->where('blocker_id', $b)->where('blocked_id', $a);
        })->exists();
    }
}