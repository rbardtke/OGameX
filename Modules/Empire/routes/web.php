<?php

use Illuminate\Support\Facades\Route;
use Modules\Empire\Http\Controllers\EmpireController;

Route::middleware(['auth', 'banned', 'globalgame', 'locale', 'firstlogin'])
    ->group(function (): void {
        Route::get('/empire', [EmpireController::class, 'index'])->name('empire.index');
    });
