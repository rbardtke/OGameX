<?php

use Illuminate\Support\Facades\Route;
use Modules\Orion\Http\Controllers\OrionAnomalyController;
use Modules\Orion\Http\Controllers\OrionController;

// Same names and URLs as when the Orion pages were part of core (views and the game's JS use them).
Route::middleware(['auth', 'banned', 'globalgame', 'locale', 'firstlogin'])->group(function (): void {
    // Interstellar Anomaly Scanner page and its actions
    Route::get('/orion', [OrionController::class, 'index'])->name('orion.index');
    Route::post('/orion/conversion', [OrionController::class, 'updateConversion'])->name('orion.conversion');
    Route::post('/orion/buy-lithium', [OrionController::class, 'buyLithium'])->name('orion.buylithium');
    Route::post('/orion/control-centre/build', [OrionController::class, 'buildControlCentre'])->name('orion.controlcentre.build');
    Route::get('/ajax/orion/control-centre', [OrionController::class, 'controlCentreAjax'])->name('orion.controlcentre.ajax');
    Route::post('/orion/control-centre/build-request', [OrionController::class, 'controlCentreBuildRequest'])->name('orion.controlcentre.buildrequest');
    Route::post('/orion/scan', [OrionAnomalyController::class, 'scan'])->name('orion.scan');
    Route::post('/orion/investigate', [OrionAnomalyController::class, 'investigate'])->name('orion.investigate');
    Route::post('/orion/buy-slot', [OrionAnomalyController::class, 'buySlot'])->name('orion.buyslot');
    Route::post('/orion/anomaly/collect', [OrionAnomalyController::class, 'collect'])->name('orion.anomaly.collect');
    Route::post('/orion/anomaly/remove', [OrionAnomalyController::class, 'remove'])->name('orion.anomaly.remove');
});
