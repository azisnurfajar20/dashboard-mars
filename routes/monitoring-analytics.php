<?php

use App\Http\Controllers\MarketingAnalyticsController;
use Illuminate\Support\Facades\Route;

Route::prefix('monitoring')->name('monitoring.')->middleware(['can:mars.monitoring', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('analytics', [MarketingAnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('analytics/export', [MarketingAnalyticsController::class, 'export'])
        ->middleware('can:mars.monitoring.export')->name('analytics.export');
});
