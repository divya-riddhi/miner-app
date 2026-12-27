<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PoolChangeLog extends Model
{
    public const UPDATED_AT = null; // audit rows are never updated

    protected $fillable = ['user_id', 'miner_id', 'old_pool_url', 'new_pool_url', 'ip_address'];
}
