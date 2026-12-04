<?php

use App\Http\Controllers\AdmissionRegistrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('admission')->name('admission.')->middleware(['can:mars.admission.registration', 'cache.headers:private;no_store'])->group(function (): void {
    Route::get('registrations/export', [AdmissionRegistrationController::class, 'export'])->name('registrations.export');
    Route::post('registrations/policy', [AdmissionRegistrationController::class, 'storePolicy'])
        ->middleware('can:mars.admission.decide')->name('registrations.policy.store');
    Route::post('registrations/batches', [AdmissionRegistrationController::class, 'storeBatch'])
        ->middleware('can:mars.admission.decide')->name('registrations.batches.store');
    Route::get('registrations/{registration}/confirmation', [AdmissionRegistrationController::class, 'confirmation'])
        ->whereNumber('registration')->name('registrations.confirmation');
    Route::resource('registrations', AdmissionRegistrationController::class)->except(['destroy']);
});
