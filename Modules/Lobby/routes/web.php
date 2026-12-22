<?php

use Illuminate\Support\Facades\Route;
use Modules\Lobby\Http\Controllers\LobbyAssetController;

// Public: the start page needs them before login, and they hold no player data.
Route::get('/lobby-assets/{file}', [LobbyAssetController::class, 'show'])
    ->where('file', 'lobby\.css|lobby\.js|space\.js|sky\.webp')
    ->name('lobby.asset');
