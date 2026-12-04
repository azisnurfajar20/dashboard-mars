<?php

use App\Http\Controllers\ActionController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\LeadController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return to_route($request->user() ? 'dashboard' : 'login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', \App\Http\Controllers\DashboardController::class)
        ->middleware('cache.headers:private;no_store')->name('dashboard');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    require __DIR__.'/marketing-pipeline.php';
    require __DIR__.'/marketing-engagement.php';
    require __DIR__.'/marketing-planning.php';

    require __DIR__.'/monitoring-analytics.php';
    if (is_file(__DIR__.'/monitoring-activities.php')) {
        require __DIR__.'/monitoring-activities.php';
    }

    require __DIR__.'/admission-applicants.php';
    require __DIR__.'/admission-assessment.php';
    require __DIR__.'/admission-registration.php';
    require __DIR__.'/admission-payments.php';

    Route::prefix('leads')->name('leads.')->middleware(['can:mars.leads', 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [LeadController::class, 'index'])->name('index');
        Route::get('/create', [LeadController::class, 'create'])->name('create');
        Route::post('/', [LeadController::class, 'store'])->name('store');
        Route::get('/{lead}', [LeadController::class, 'show'])->whereNumber('lead')->name('show');
        Route::get('/{lead}/edit', [LeadController::class, 'edit'])->whereNumber('lead')->name('edit');
        Route::patch('/{lead}', [LeadController::class, 'update'])->whereNumber('lead')->name('update');
    });

    Route::prefix('actions')->name('actions.')->middleware(['can:mars.actions', 'cache.headers:private;no_store'])->group(function () {
        Route::get('/', [ActionController::class, 'index'])->name('index');
        Route::patch('/{task}/complete', [ActionController::class, 'complete'])->whereNumber('task')->name('complete');
    });
});
