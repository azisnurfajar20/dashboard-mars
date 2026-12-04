<?php

use App\Http\Controllers\LeadPipelineController;
use Illuminate\Support\Facades\Route;

Route::prefix('marketing/pipeline')->name('marketing.pipeline.')->middleware(['can:mars.leads', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('/', [LeadPipelineController::class, 'index'])->name('index');
    Route::get('/export', [LeadPipelineController::class, 'export'])->name('export');
    Route::get('/import', [LeadPipelineController::class, 'showImport'])->name('import');
    Route::get('/import/template', [LeadPipelineController::class, 'downloadTemplate'])->name('import.template');
    Route::post('/import', [LeadPipelineController::class, 'import'])->name('import.store');
    Route::patch('/{lead}/stage', [LeadPipelineController::class, 'changeStage'])->whereNumber('lead')->name('stage');
    Route::patch('/{lead}/assignment', [LeadPipelineController::class, 'assign'])->whereNumber('lead')->name('assign');
    Route::delete('/{lead}', [LeadPipelineController::class, 'destroy'])->whereNumber('lead')->name('destroy');
});
