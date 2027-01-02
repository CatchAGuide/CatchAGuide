<?php

use App\Http\Controllers\Admin\AuthenticationController;
use App\Http\Controllers\Admin\FinancialDashboardController;
use App\Http\Controllers\Auth\LoginAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::name('auth.')->group(function () {
        Route::get('logins', [AuthenticationController::class, 'index'])->name('logins');
        Route::post('login', [AuthenticationController::class, 'login'])
            ->middleware('throttle:login')
            ->name('login');
        Route::post('logout', [LoginAuthController::class, 'logout'])->name('logout');
    });

    Route::middleware('auth:employees')->group(function () {
        require __DIR__.'/admin/panel.php';
    });
});

Route::middleware(['web', 'auth:employees'])->group(function () {
    Route::get('/api/admin/financial-dashboard', [FinancialDashboardController::class, 'data'])
        ->name('admin.api.financial-dashboard');
});
