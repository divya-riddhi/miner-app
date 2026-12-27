<?php

use App\Http\Controllers\AvatarController;
use App\Http\Controllers\MinerController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/miners', [MinerController::class, 'index'])->name('miners.index');
    Route::post('/miners', [MinerController::class, 'store'])->name('miners.store');
    Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-updates')
        ->name('miners.pool');

    Route::get('/avatar', [AvatarController::class, 'edit'])->name('avatar.edit');
    Route::post('/avatar', [AvatarController::class, 'update'])->name('avatar.update');
    Route::get('/avatar/image', [AvatarController::class, 'show'])->name('avatar.show');
});
