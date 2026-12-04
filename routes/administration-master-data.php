<?php

use App\Http\Controllers\Administration\MasterDataController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:mars.admin.master-data'])
    ->prefix('administration/master-data')->name('administration.master-data.')
    ->group(function (): void {
        Route::get('/{category}/import', [MasterDataController::class, 'importForm'])->name('import.form');
        Route::post('/{category}/import/preview', [MasterDataController::class, 'previewImport'])->name('import.preview');
        Route::post('/{category}/import/confirm', [MasterDataController::class, 'confirmImport'])->name('import.confirm');
        Route::get('/{category}/export', [MasterDataController::class, 'export'])
            ->middleware('can:mars.admin.master-data.export')->name('export');
        Route::get('/{category}', [MasterDataController::class, 'index'])->name('index');
        Route::get('/{category}/create', [MasterDataController::class, 'create'])->name('create');
        Route::post('/{category}', [MasterDataController::class, 'store'])->name('store');
        Route::get('/{category}/{record}/edit', [MasterDataController::class, 'edit'])->whereNumber('record')->name('edit');
        Route::put('/{category}/{record}', [MasterDataController::class, 'update'])->whereNumber('record')->name('update');
        Route::patch('/{category}/{record}/toggle', [MasterDataController::class, 'toggle'])->whereNumber('record')->name('toggle');
        Route::delete('/{category}/{record}', [MasterDataController::class, 'destroy'])->whereNumber('record')->name('destroy');
    });
