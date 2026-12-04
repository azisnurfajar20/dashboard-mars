<?php

use App\Http\Controllers\ActionController;
use App\Http\Controllers\Administration\AuditLogController;
use App\Http\Controllers\Administration\RoleController;
use App\Http\Controllers\Administration\SettingsController;
use App\Http\Controllers\Administration\UserController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\DashboardController;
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
    Route::get('/dashboard', DashboardController::class)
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

    Route::middleware('can:mars.admin.audit')->prefix('administration/audit-logs')
        ->name('administration.audit-logs.')->group(function (): void {
            Route::get('/', [AuditLogController::class, 'index'])
                ->name('index');
            Route::get('/export', [AuditLogController::class, 'export'])
                ->middleware('can:mars.admin.audit.export')->name('export');
            Route::get('/{auditLog}', [AuditLogController::class, 'show'])
                ->whereNumber('auditLog')->name('show');
        });

    Route::middleware('can:mars.admin.users')->prefix('administration/users')
        ->name('administration.users.')->group(function (): void {
            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::get('/export', [UserController::class, 'export'])->middleware('can:mars.admin.users.export')->name('export');
            Route::get('/create', [UserController::class, 'create'])->name('create');
            Route::post('/', [UserController::class, 'store'])->name('store');
            Route::post('/{user}/password-reset', [UserController::class, 'sendPasswordReset'])->whereNumber('user')->name('password-reset');
            Route::get('/{user}', [UserController::class, 'show'])->whereNumber('user')->name('show');
            Route::get('/{user}/edit', [UserController::class, 'edit'])->whereNumber('user')->name('edit');
            Route::put('/{user}', [UserController::class, 'update'])->whereNumber('user')->name('update');
        });

    Route::middleware('can:mars.admin.roles')->prefix('administration/roles')
        ->name('administration.roles.')->group(function (): void {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::get('/create', [RoleController::class, 'create'])->name('create');
            Route::post('/', [RoleController::class, 'store'])->name('store');
            Route::post('/{role}/duplicate', [RoleController::class, 'duplicate'])->whereNumber('role')->name('duplicate');
            Route::get('/{role}/edit', [RoleController::class, 'edit'])->whereNumber('role')->name('edit');
            Route::put('/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('update');
            Route::delete('/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('destroy');
        });

    Route::middleware('can:mars.admin.settings')->prefix('administration/settings')
        ->name('administration.settings.')->group(function (): void {
            Route::get('/', [SettingsController::class, 'edit'])->name('edit');
            Route::put('/', [SettingsController::class, 'update'])->name('update');
        });

    if (is_file(__DIR__.'/administration-automation.php')) {
        require __DIR__.'/administration-automation.php';
    }
    if (is_file(__DIR__.'/administration-master-data.php')) {
        require __DIR__.'/administration-master-data.php';
    }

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
