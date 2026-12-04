<?php

use App\Http\Controllers\ActivityReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('monitoring/activities')->name('monitoring.activities.')
    ->middleware(['can:mars.monitoring', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::get('/', [ActivityReportController::class, 'index'])->name('index');
        Route::get('/export', [ActivityReportController::class, 'export'])
            ->middleware('can:mars.monitoring.export')->name('export');
        Route::get('/create', [ActivityReportController::class, 'create'])->name('create');
        Route::post('/', [ActivityReportController::class, 'store'])
            ->middleware('can:mars.monitoring.manage_activities')->name('store');
        Route::get('/manual/{manualActivity}/document', [ActivityReportController::class, 'document'])
            ->whereNumber('manualActivity')->name('document');
        Route::get('/manual/{manualActivity}/edit', [ActivityReportController::class, 'edit'])
            ->whereNumber('manualActivity')->name('edit');
        Route::put('/manual/{manualActivity}', [ActivityReportController::class, 'update'])
            ->whereNumber('manualActivity')->middleware('can:mars.monitoring.manage_activities')->name('update');
        Route::patch('/manual/{manualActivity}/archive', [ActivityReportController::class, 'archive'])
            ->whereNumber('manualActivity')->middleware('can:mars.monitoring.manage_activities')->name('archive');
    });
