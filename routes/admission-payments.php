<?php

use App\Http\Controllers\AdmissionPaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('admission/payments')->name('admission.payments.')
    ->middleware(['can:mars.admission.finance', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::get('/', [AdmissionPaymentController::class, 'index'])->name('index');
        Route::get('export', [AdmissionPaymentController::class, 'export'])->name('export');
        Route::get('{plan}', [AdmissionPaymentController::class, 'show'])->whereNumber('plan')->name('show');
        Route::get('{plan}/transactions/{payment}/receipt', [AdmissionPaymentController::class, 'receipt'])
            ->whereNumber(['plan', 'payment'])->name('receipt');

        Route::middleware('can:mars.admission.finance')->group(function (): void {
            Route::get('tariffs', [AdmissionPaymentController::class, 'tariffs'])->name('tariffs');
            Route::post('tariffs', [AdmissionPaymentController::class, 'storeTariff'])->name('tariffs.store');
            Route::patch('tariffs/{tariff}/toggle', [AdmissionPaymentController::class, 'toggleTariff'])->whereNumber('tariff')->name('tariffs.toggle');
            Route::get('create', [AdmissionPaymentController::class, 'create'])->name('create');
            Route::post('/', [AdmissionPaymentController::class, 'store'])->name('store');
            Route::get('{plan}/edit', [AdmissionPaymentController::class, 'edit'])->whereNumber('plan')->name('edit');
            Route::patch('{plan}', [AdmissionPaymentController::class, 'update'])->whereNumber('plan')->name('update');
            Route::patch('{plan}/cancel', [AdmissionPaymentController::class, 'cancel'])->whereNumber('plan')->name('cancel');
            Route::patch('{plan}/installments/{installment}', [AdmissionPaymentController::class, 'reschedule'])
                ->whereNumber(['plan', 'installment'])->name('reschedule');
            Route::post('{plan}/installments/{installment}/transactions', [AdmissionPaymentController::class, 'record'])
                ->whereNumber(['plan', 'installment'])->name('record');
            Route::patch('{plan}/transactions/{payment}', [AdmissionPaymentController::class, 'transition'])
                ->whereNumber(['plan', 'payment'])->name('transition');
            Route::get('{plan}/transactions/{payment}/proof', [AdmissionPaymentController::class, 'proof'])
                ->whereNumber(['plan', 'payment'])->name('proof');
        });
    });
