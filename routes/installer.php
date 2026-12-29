<?php

use App\Http\Controllers\InstallerController;
use App\Http\Middleware\EnsureInstallerNotInstalled;
use Illuminate\Support\Facades\Route;

Route::prefix('install')->name('installer.')->middleware(['web'])->group(function () {
    Route::middleware(EnsureInstallerNotInstalled::class)->group(function () {
        Route::get('/', [InstallerController::class, 'welcome'])->name('welcome');
        Route::get('/requirements', [InstallerController::class, 'requirements'])->name('requirements');

        Route::get('/database', [InstallerController::class, 'database'])->name('database');
        Route::post('/database/test', [InstallerController::class, 'testDatabase'])->middleware('throttle:installer-test')->name('database.test');
        Route::post('/database/save', [InstallerController::class, 'saveDatabase'])->middleware('throttle:installer-step')->name('database.save');

        Route::get('/settings', [InstallerController::class, 'settings'])->name('settings');
        Route::post('/settings/save', [InstallerController::class, 'saveSettings'])->middleware('throttle:installer-step')->name('settings.save');

        Route::get('/store', [InstallerController::class, 'store'])->name('store');
        Route::post('/store/save', [InstallerController::class, 'saveStore'])->middleware('throttle:installer-step')->name('store.save');

        Route::get('/admin', [InstallerController::class, 'admin'])->name('admin');
        Route::post('/admin/save', [InstallerController::class, 'saveAdmin'])->middleware('throttle:installer-step')->name('admin.save');

        Route::get('/install', [InstallerController::class, 'install'])->name('install');
        Route::post('/process', [InstallerController::class, 'processInstallation'])->middleware('throttle:installer-process')->name('process');
    });

    // Completion is shown after installation, so it is deliberately outside
    // the not-installed guard; the controller verifies installed state itself.
    Route::get('/complete', [InstallerController::class, 'complete'])->name('complete');
});
