<?php

use Illuminate\Support\Facades\Route;
use Modules\AdminPanel\Http\Controllers\DarkMatterController;
use Modules\AdminPanel\Http\Controllers\DashboardController;
use Modules\AdminPanel\Http\Controllers\PlayersController;

Route::middleware(['auth', 'globalgame', 'locale', 'admin'])
    ->prefix('admin-panel')
    ->name('adminpanel.')
    ->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/players', [PlayersController::class, 'index'])->name('players');
        Route::get('/players/{user}', [PlayersController::class, 'show'])->whereNumber('user')->name('players.show');
        Route::post('/players/{user}/dark-matter', [PlayersController::class, 'darkMatter'])->whereNumber('user')->name('players.darkmatter');
        Route::post('/players/{user}/officers', [PlayersController::class, 'officers'])->whereNumber('user')->name('players.officers');
        Route::get('/dark-matter', [DarkMatterController::class, 'index'])->name('darkmatter');
    });
