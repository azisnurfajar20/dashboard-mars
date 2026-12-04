<?php

use App\Http\Controllers\AdmissionApplicantController;
use App\Http\Controllers\AdmissionDocumentController;
use Illuminate\Support\Facades\Route;

Route::prefix('admission')->name('admission.')->middleware('cache.headers:private;no_store')->group(function (): void {
    Route::post('applicants/convert/{lead}', [AdmissionApplicantController::class, 'convert'])->whereNumber('lead')->name('applicants.convert');

    Route::middleware('can:mars.admission')->group(function (): void {
        Route::get('applicants/export', [AdmissionApplicantController::class, 'export'])->name('applicants.export');
        Route::post('applicants/import', [AdmissionApplicantController::class, 'import'])->name('applicants.import');
        Route::post('applicants/bulk', [AdmissionApplicantController::class, 'bulk'])->name('applicants.bulk');
        Route::patch('applicants/{applicant}/review', [AdmissionApplicantController::class, 'review'])->whereNumber('applicant')->name('applicants.review');
        Route::resource('applicants', AdmissionApplicantController::class);
        Route::post('applicants/{applicant}/documents', [AdmissionDocumentController::class, 'store'])->whereNumber('applicant')->name('applicants.documents.store');
        Route::get('applicants/{applicant}/documents/{document}', [AdmissionDocumentController::class, 'download'])->whereNumber(['applicant', 'document'])->name('applicants.documents.download');
        Route::patch('applicants/{applicant}/documents/{document}', [AdmissionDocumentController::class, 'verify'])->whereNumber(['applicant', 'document'])->name('applicants.documents.verify');
    });
});
