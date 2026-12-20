<?php

use Illuminate\Support\Facades\Route;
use Modules\CombatSimulator\Http\Controllers\CombatSimulatorController;

Route::middleware(['auth', 'banned', 'globalgame', 'locale', 'firstlogin'])
    ->group(function (): void {
        Route::get('/simulator', [CombatSimulatorController::class, 'index'])->name('combatsimulator.index');
        // The data of a report, by its API key (any logged-in player with the key, as on live).
        Route::get('/simulator/report/{key}', [CombatSimulatorController::class, 'report'])->name('combatsimulator.report');
        Route::get('/simulator/app/{file}', [CombatSimulatorController::class, 'app'])
            ->where('file', '[A-Za-z0-9_\-]+\.(js|css)')
            ->name('combatsimulator.app');
        Route::get('/simulator/engine.wasm', [CombatSimulatorController::class, 'engine'])->name('combatsimulator.engine');
    });
