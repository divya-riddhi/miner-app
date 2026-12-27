<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Miner extends Model
{
    // user_id is deliberately NOT fillable: the owner is always set from auth(), never from the request
    protected $fillable = ['name', 'ip_address', 'pool_url', 'worker_name'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function poolChanges(): HasMany
    {
        return $this->hasMany(PoolChangeLog::class);
    }
}
