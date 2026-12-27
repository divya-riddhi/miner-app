<?php

namespace App\Http\Controllers;

use App\Models\Miner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MinerController extends Controller
{
    // stratum+tcp:// or stratum+ssl://, then host:port and nothing else. \z (not $) so a trailing newline can't sneak through
    public const POOL_URL_RULE = 'regex:/^stratum\+(tcp|ssl):\/\/[A-Za-z0-9.-]+:[0-9]{1,5}\z/';

    public function index(Request $request)
    {
        return view('miners.index', [
            'miners' => $request->user()->miners()->latest()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'ip_address' => ['required', 'ip'],
            'pool_url' => ['required', 'string', 'max:255', self::POOL_URL_RULE],
            'worker_name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+\z/'],
        ]);

        // Owner comes from the logged-in user, never from the form
        $request->user()->miners()->create($data);

        return redirect()->route('miners.index')->with('status', 'Miner added.');
    }

    public function updatePool(Request $request, Miner $miner)
    {
        Gate::authorize('update', $miner); // 403 if it's not your miner

        $data = $request->validate([
            'pool_url' => ['required', 'string', 'max:255', self::POOL_URL_RULE],
        ]);

        $old = $miner->pool_url;

        if ($old === $data['pool_url']) {
            return back()->with('status', 'Pool URL unchanged.');
        }

        // Update and audit row succeed or fail together
        DB::transaction(function () use ($request, $miner, $old, $data) {
            $miner->update(['pool_url' => $data['pool_url']]);

            $miner->poolChanges()->create([
                'user_id' => $request->user()->id,
                'old_pool_url' => $old,
                'new_pool_url' => $data['pool_url'],
                'ip_address' => $request->ip(),
            ]);
        });

        return back()->with('status', 'Pool URL updated.');
    }
}
