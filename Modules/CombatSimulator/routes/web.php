<?php

use Illuminate\Support\Facades\Route;
use Modules\CombatSimulator\Http\Controllers\CombatSimulatorController;

Route::middleware(['auth', 'banned', 'globalgame', 'locale', 'firstlogin'])
    ->group(function (): void {
        Route::get('/simulator', [CombatSimulatorController::class, 'index'])->name('combatsimulator.index');
        // The data of a report, by its API key (any logged-in player with the key, as on live).
        Route::get('/simulator/report/{key}', [CombatSimulatorController::class, 'report'])->name('combatsimulator.report');
        Route::post('/simulator/flight', [CombatSimulatorController::class, 'flight'])->name('combatsimulator.flight');
        Route::get('/simulator/assets/{file}', [CombatSimulatorController::class, 'asset'])
            ->where('file', '[a-z_\-]+\.(js|wasm)')
            ->name('combatsimulator.asset');
    });
