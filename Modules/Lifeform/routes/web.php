<?php

use Illuminate\Support\Facades\Route;
use Modules\Lifeform\Http\Controllers\Admin\ArtefactShopController as AdminArtefactShopController;
use Modules\Lifeform\Http\Controllers\ArtefactShopController;
use Modules\Lifeform\Http\Controllers\DiscoveryController;
use Modules\Lifeform\Http\Controllers\LifeformBonusesController;
use Modules\Lifeform\Http\Controllers\LifeformController;

// Same names and URLs as when the lifeform pages were part of core (core views and the game's JS use them).
Route::middleware(['auth', 'banned', 'globalgame', 'locale', 'firstlogin'])->group(function (): void {
    // Lifeforms
    Route::get('/lifeform', [LifeformController::class, 'index'])->name('lifeform.index');
    Route::get('/lifeform/research', [LifeformController::class, 'research'])->name('lifeform.research');
    Route::get('/lifeform/settings', [LifeformController::class, 'settings'])->name('lifeform.settings');
    Route::post('/lifeform/species', [LifeformController::class, 'switchSpecies'])->name('lifeform.species');
    Route::post('/lifeform/deactivate', [LifeformController::class, 'deactivateSpecies'])->name('lifeform.deactivate');
    Route::post('/lifeform/add-buildrequest', [LifeformController::class, 'addBuildRequest'])->name('lifeform.addbuildrequest');
    Route::post('/lifeform/cancel-buildrequest', [LifeformController::class, 'cancelBuildRequest'])->name('lifeform.cancelbuildrequest');
    Route::get('/ajax/lifeform/details', [LifeformController::class, 'details'])->name('lifeform.details');
    Route::get('/ajax/lifeform/techtree', [LifeformController::class, 'techtree'])->name('lifeform.techtree');
    Route::post('/ajax/lifeform/build', [LifeformController::class, 'ajaxBuild'])->name('lifeform.ajaxbuild');
    Route::post('/ajax/lifeform/halve', [LifeformController::class, 'halve'])->name('lifeform.halve');
    Route::post('/ajax/lifeform/complete', [LifeformController::class, 'complete'])->name('lifeform.complete');
    Route::post('/lifeform/pick-research', [LifeformController::class, 'pickResearch'])->name('lifeform.pickresearch');
    Route::post('/lifeform/reset-tier', [LifeformController::class, 'resetTier'])->name('lifeform.resettier');
    Route::post('/lifeform/xp', [LifeformController::class, 'setXp'])->name('lifeform.xp');

    // Lifeform Player Bonuses (button on the resource settings page)
    Route::get('/resources/lifeform-bonuses', [LifeformBonusesController::class, 'index'])->name('resources.lifeformbonuses');

    // Discovery missions from the galaxy view
    Route::post('/ajax/galaxy/discover', [DiscoveryController::class, 'discover'])->name('galaxy.discover');
    Route::post('/ajax/galaxy/discover-system', [DiscoveryController::class, 'discoverSystem'])->name('galaxy.discover-system');

    // Artefact Shop
    Route::get('/artefact-shop', [ArtefactShopController::class, 'index'])->name('artefactshop.index');
    Route::post('/artefact-shop', [ArtefactShopController::class, 'claim'])->name('artefactshop.claim');
});

Route::middleware(['auth', 'globalgame', 'locale', 'admin'])->group(function (): void {
    // Artefact Shop setup
    Route::get('/admin/artefact-shop', [AdminArtefactShopController::class, 'index'])->name('admin.artefactshop.index');
    Route::post('/admin/artefact-shop', [AdminArtefactShopController::class, 'update'])->name('admin.artefactshop.update');
    Route::post('/admin/artefact-shop/grant', [AdminArtefactShopController::class, 'grant'])->name('admin.artefactshop.grant');
});
