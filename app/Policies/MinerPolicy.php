<?php

namespace App\Policies;

use App\Models\Miner;
use App\Models\User;

class MinerPolicy
{
    // Only the owner may change a miner
    public function update(User $user, Miner $miner): bool
    {
        return $user->id === $miner->user_id;
    }
}
