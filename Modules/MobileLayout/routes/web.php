<?php

use Illuminate\Support\Facades\Route;
use Modules\MobileLayout\Http\Controllers\MobileAssetController;

// Public: the login page needs the assets too, and they hold no player data.
Route::get('/mobile-layout/{area}.{type}', [MobileAssetController::class, 'show'])
    ->where('area', 'ingame|outgame')
    ->where('type', 'css|js')
    ->name('mobilelayout.asset');
