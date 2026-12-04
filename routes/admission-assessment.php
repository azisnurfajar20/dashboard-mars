<?php

use App\Http\Controllers\AdmissionInterviewController;
use App\Http\Controllers\AdmissionMessageController;
use App\Http\Controllers\SelectionDecisionController;
use Illuminate\Support\Facades\Route;

Route::prefix('admission')->name('admission.')->middleware(['can:mars.admission.interviews', 'cache.headers:private;no_store'])->group(function () {
    Route::get('interviews', [AdmissionInterviewController::class, 'index'])->name('interviews.index');
    Route::get('interviews/create', [AdmissionInterviewController::class, 'create'])->name('interviews.create');
    Route::get('interviews/export', [AdmissionInterviewController::class, 'export'])->name('interviews.export');
    Route::post('interviews', [AdmissionInterviewController::class, 'store'])->name('interviews.store');
    Route::get('interviews/{interview}', [AdmissionInterviewController::class, 'show'])->whereNumber('interview')->name('interviews.show');
    Route::match(['get', 'post'], 'interviews/{interview}/message', [AdmissionMessageController::class, 'interview'])->whereNumber('interview')->name('interviews.message');
    Route::patch('interviews/{interview}/schedule', [AdmissionInterviewController::class, 'reschedule'])->whereNumber('interview')->name('interviews.reschedule');
    Route::patch('interviews/{interview}/status', [AdmissionInterviewController::class, 'status'])->whereNumber('interview')->name('interviews.status');
    Route::post('interviews/{interview}/assessment', [AdmissionInterviewController::class, 'assess'])
        ->middleware('can:mars.admission.assessment')->whereNumber('interview')->name('interviews.assess');
});

Route::prefix('admission')->name('admission.')->middleware(['can:mars.admission.selection', 'cache.headers:private;no_store'])->group(function () {
    Route::get('selection', [SelectionDecisionController::class, 'index'])->name('selection.index');
    Route::get('selection/export', [SelectionDecisionController::class, 'export'])->name('selection.export');
    Route::get('selection/announcement', [SelectionDecisionController::class, 'announcement'])->name('selection.announcement');
    Route::get('selection/{application}', [SelectionDecisionController::class, 'show'])->whereNumber('application')->name('selection.show');
    Route::post('selection', [SelectionDecisionController::class, 'draft'])->name('selection.draft');
    Route::post('selection/approve', [SelectionDecisionController::class, 'approve'])->middleware('can:mars.admission.decide')->name('selection.approve');
    Route::match(['get', 'post'], 'selection/{decision}/message', [AdmissionMessageController::class, 'selection'])->whereNumber('decision')->name('selection.message');
    Route::post('selection/{decision}/conditions', [SelectionDecisionController::class, 'verifyConditions'])->middleware('can:mars.admission.decide')->whereNumber('decision')->name('selection.conditions');
    Route::post('selection/{decision}/publish', [SelectionDecisionController::class, 'publish'])->middleware('can:mars.admission.decide')->whereNumber('decision')->name('selection.publish');
});
