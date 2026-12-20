<?php

use Illuminate\Support\Facades\Route;
use Modules\MultiUniverse\Http\Controllers\EnterUniverseController;
use Modules\MultiUniverse\Http\Controllers\UniversesAdminController;

Route::get('/universe/enter', EnterUniverseController::class)->name('multiuniverse.enter');

Route::middleware(['auth', 'globalgame', 'locale', 'admin'])->group(function (): void {
    Route::get('/admin/universes', [UniversesAdminController::class, 'index'])->name('multiuniverse.admin.index');
    Route::post('/admin/universes', [UniversesAdminController::class, 'store'])->name('multiuniverse.admin.store');
    Route::post('/admin/universes/{universe}', [UniversesAdminController::class, 'update'])->whereNumber('universe')->name('multiuniverse.admin.update');
});
