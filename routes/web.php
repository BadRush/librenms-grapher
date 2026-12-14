<?php

declare(strict_types=1);

use BadRush\Grapher\Http\Controllers\AssetController;
use BadRush\Grapher\Http\Controllers\BundleController;
use BadRush\Grapher\Http\Controllers\DashboardController;
use BadRush\Grapher\Http\Controllers\GrapherListWidgetController;
use BadRush\Grapher\Http\Controllers\ImageController;
use BadRush\Grapher\Http\Controllers\LookupController;
use BadRush\Grapher\Http\Controllers\TvController;
use BadRush\Grapher\Http\Controllers\TvTokenController;
use BadRush\Grapher\Http\Middleware\TvTokenOrAuth;
use Illuminate\Support\Facades\Route;

// Pre-built Vite bundle served from package dist/ (no vendor:publish needed)
Route::get('/grapher/assets/{path}', [BundleController::class, 'show'])
    ->where('path', '.*')
    ->name('grapher.bundle');

// Publicly readable re-encoded raster vendor icons for TV Display & PNG export
Route::middleware('web')
    ->get('/grapher/vendor-icons/{asset}', [AssetController::class, 'showPublic'])
    ->whereNumber('asset')
    ->name('grapher.vendor-icon');

// Authenticated Builder & Management routes
Route::middleware(['web', 'auth'])->prefix('grapher')->name('grapher.')->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('index');
    Route::get('/dashboards/{dashboard:slug}/edit', [DashboardController::class, 'edit'])->name('edit');

    Route::prefix('api')->name('api.')->group(function (): void {
        Route::get('/dashboards', [DashboardController::class, 'apiIndex'])->name('dashboards.index');
        Route::post('/dashboards', [DashboardController::class, 'apiStore'])->name('dashboards.store');
        Route::post('/dashboards/import-json', [DashboardController::class, 'apiImportJson'])->name('dashboards.import-json');
        Route::get('/dashboards/{dashboard:slug}', [DashboardController::class, 'apiShow'])->name('dashboards.show');
        Route::put('/dashboards/{dashboard:slug}', [DashboardController::class, 'apiUpdate'])->name('dashboards.update');
        Route::delete('/dashboards/{dashboard:slug}', [DashboardController::class, 'apiDestroy'])->name('dashboards.destroy');
        Route::post('/dashboards/{dashboard:slug}/duplicate', [DashboardController::class, 'apiDuplicate'])->name('dashboards.duplicate');
        Route::get('/dashboards/{dashboard:slug}/export', [DashboardController::class, 'apiExport'])->name('dashboards.export');
        Route::post('/dashboards/{dashboard:slug}/token/rotate', [DashboardController::class, 'apiRotateToken'])->name('dashboards.token.rotate');
        Route::delete('/dashboards/{dashboard:slug}/token', [DashboardController::class, 'apiRevokeToken'])->name('dashboards.token.revoke');

        Route::get('/tv-tokens', [TvTokenController::class, 'index'])->name('tv-tokens.index');
        Route::post('/tv-tokens', [TvTokenController::class, 'store'])->name('tv-tokens.store');
        Route::delete('/tv-tokens/{tvToken}', [TvTokenController::class, 'destroy'])->name('tv-tokens.destroy');

        Route::get('/assets', [AssetController::class, 'index'])->name('assets.index');
        Route::post('/assets', [AssetController::class, 'store'])->name('assets.store');
        Route::post('/assets/sync', [AssetController::class, 'sync'])->name('assets.sync');
        Route::delete('/assets/{asset}', [AssetController::class, 'destroy'])->whereNumber('asset')->name('assets.destroy');

        Route::get('/lookup/ports', [LookupController::class, 'ports'])
            ->middleware('throttle:60,1')
            ->name('lookup.ports');
    });
});

// Dual-Auth TV Display, Server PNG Snapshots & Telemetry API (LibreNMS auth OR revocable TV Display Token)
Route::middleware(['web', TvTokenOrAuth::class])->prefix('grapher')->name('grapher.')->group(function (): void {
    Route::get('/tv/{dashboard:slug}.png', [ImageController::class, 'dashboardPng'])
        ->middleware('throttle:60,1')
        ->name('tv.png');
    Route::get('/tv/{dashboard:slug}/panel/{panel}.png', [ImageController::class, 'panelPng'])
        ->whereNumber('panel')
        ->middleware('throttle:60,1')
        ->name('tv.panel.png');
    Route::get('/tv/{dashboard:slug}', [TvController::class, 'show'])->name('tv');
    Route::get('/api/tv/{dashboard:slug}/data', [TvController::class, 'data'])
        ->middleware('throttle:120,1')
        ->name('api.tv.data');
});

// Native LibreNMS Dashboard Widget (auto-discovered by DashboardController::listWidgets() via prefix 'ajax/dash')
Route::middleware(['web', 'auth'])->prefix('ajax/dash')->name('widget.')->group(function (): void {
    Route::post('grapher-list', GrapherListWidgetController::class)->name('grapher-list');
});
