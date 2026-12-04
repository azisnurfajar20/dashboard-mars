<?php

use App\Http\Controllers\Administration\AutomationRuleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['can:mars.admin.automation', 'cache.headers:private;no_store'])
    ->prefix('administration/automation')->name('administration.automation.')
    ->group(function (): void {
        Route::get('/', [AutomationRuleController::class, 'index'])->name('index');
        Route::get('/create', [AutomationRuleController::class, 'create'])->name('create');
        Route::post('/', [AutomationRuleController::class, 'store'])->name('store');
        Route::get('/{automationRule}/edit', [AutomationRuleController::class, 'edit'])->whereNumber('automationRule')->name('edit');
        Route::put('/{automationRule}', [AutomationRuleController::class, 'update'])->whereNumber('automationRule')->name('update');
        Route::post('/{automationRule}/duplicate', [AutomationRuleController::class, 'duplicate'])->whereNumber('automationRule')->name('duplicate');
        Route::patch('/{automationRule}/toggle', [AutomationRuleController::class, 'toggle'])->whereNumber('automationRule')->name('toggle');
        Route::post('/{automationRule}/dry-run', [AutomationRuleController::class, 'dryRun'])
            ->middleware('can:mars.admin.automation.execute')->whereNumber('automationRule')->name('dry-run');
        Route::post('/{automationRule}/execute', [AutomationRuleController::class, 'execute'])
            ->middleware('can:mars.admin.automation.execute')->whereNumber('automationRule')->name('execute');
    });
