<?php

use App\Http\Controllers\MarketingCalendarController;
use App\Http\Controllers\MarketingContentController;
use Illuminate\Support\Facades\Route;

Route::prefix('marketing')->name('marketing.')->middleware(['can:mars.marketing.content', 'cache.headers:private;no_store'])->group(function () {
    Route::get('content/{content}/attachment', [MarketingContentController::class, 'attachment'])->whereNumber('content')->name('content.attachment');
    Route::post('content/{content}/duplicate', [MarketingContentController::class, 'duplicate'])->whereNumber('content')->name('content.duplicate');
    Route::resource('content', MarketingContentController::class);
});

Route::prefix('marketing')->name('marketing.')->middleware(['can:mars.marketing.calendar', 'cache.headers:private;no_store'])->group(function () {
    Route::resource('calendar', MarketingCalendarController::class)->parameters(['calendar' => 'event']);
});
