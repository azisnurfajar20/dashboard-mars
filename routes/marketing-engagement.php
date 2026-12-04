<?php

use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\MessageTemplateController;
use Illuminate\Support\Facades\Route;

Route::prefix('marketing')->name('marketing.')->middleware(['can:mars.marketing.templates', 'cache.headers:private;no_store'])->group(function () {
    Route::resource('templates', MessageTemplateController::class)->except('show');
    Route::get('templates/{template}/preview', [MessageTemplateController::class, 'preview'])->name('templates.preview');
    Route::post('templates/{template}/favorite', [MessageTemplateController::class, 'favorite'])->name('templates.favorite');
    Route::post('templates/{template}/duplicate', [MessageTemplateController::class, 'duplicate'])->name('templates.duplicate');
    Route::post('templates/{template}/use', [MessageTemplateController::class, 'useMessage'])->name('templates.use');

});

Route::prefix('marketing')->name('marketing.')->middleware(['can:mars.actions', 'cache.headers:private;no_store'])->group(function () {
    Route::resource('followups', FollowUpController::class)->except(['show', 'destroy']);
    Route::patch('followups/{followup}/complete', [FollowUpController::class, 'complete'])->whereNumber('followup')->name('followups.complete');
    Route::patch('followups/{followup}/cancel', [FollowUpController::class, 'cancel'])->whereNumber('followup')->name('followups.cancel');
});
