<?php

use App\Http\Controllers\Admin\Crm\CaseActionsController;
use App\Http\Controllers\Admin\Crm\CaseProductController;
use App\Http\Controllers\Admin\Crm\CasesController;
use App\Http\Controllers\Admin\Crm\RulesController;
use App\Http\Controllers\Admin\Crm\TodayController;
use App\Http\Middleware\EnsureBackofficeEnabled;
use App\Http\Middleware\EnsureCrmEnabled;
use Illuminate\Support\Facades\Route;

/*
 * The new admin ("backoffice", BACKOFFICE_ENABLED), built from the CRM mockup. It has every page
 * of the old /admin (routes/web/admin/panel.php, same controllers and views, in its own shell:
 * App\Support\Backoffice\AdminShell) plus the Sales CRM, which lives only here (CRM_ENABLED).
 */
Route::prefix('backoffice')->name('backoffice.')->middleware([EnsureBackofficeEnabled::class, 'auth:employees'])->group(function () {
    require __DIR__.'/admin/panel.php';

    // Sales CRM: To do today, All requests, Rules & logic, case page, Add case.
    Route::prefix('sales')->name('sales.')->middleware(EnsureCrmEnabled::class)->group(function () {
        Route::get('/today', TodayController::class)->name('today');
        Route::get('/cases', [CasesController::class, 'index'])->name('cases.index');
        Route::get('/rules', RulesController::class)->name('rules');
        Route::get('/cases/create', [CasesController::class, 'create'])->name('cases.create');
        Route::post('/cases', [CasesController::class, 'store'])->name('cases.store');
        Route::get('/cases/{crmCase}', [CasesController::class, 'show'])->whereNumber('crmCase')->name('cases.show');
        Route::controller(CaseActionsController::class)->prefix('/cases/{crmCase}')->whereNumber('crmCase')->name('cases.')->group(function () {
            Route::post('/status', 'status')->name('status');
            Route::post('/follow-up', 'followUp')->name('follow-up');
            Route::post('/owner', 'owner')->name('owner');
            Route::post('/notes', 'note')->name('note');
            Route::post('/tasks/{taskKey}/done', 'taskDone')->where('taskKey', '[a-z0-9_]+')->name('task-done');
        });
        Route::controller(CaseProductController::class)->prefix('/cases/{crmCase}')->whereNumber('crmCase')->name('cases.')->group(function () {
            Route::post('/tour/accept', 'acceptTour')->name('tour.accept');
            Route::post('/tour', 'updateTour')->name('tour.update');
            Route::post('/offers', 'startOffer')->name('offers.store');
            Route::get('/offers/{document}', 'editOffer')->whereNumber('document')->name('offers.edit');
            Route::post('/offers/{document}/duplicate', 'duplicateOffer')->whereNumber('document')->name('offers.duplicate');
            Route::post('/voucher/convert', 'convertVoucher')->name('voucher.convert');
            Route::post('/hand-over', 'handOver')->name('hand-over');
            Route::post('/email', 'email')->name('email');
            Route::post('/details', 'details')->name('details');
        });
    });
});
