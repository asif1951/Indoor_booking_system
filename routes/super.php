<?php

use App\Http\Controllers\Super\AuthController;
use App\Http\Controllers\Super\ClientController;
use App\Http\Controllers\Super\DashboardController;
use App\Http\Controllers\Super\PlanController;
use Illuminate\Support\Facades\Route;

// ============ SaaS SUPER ADMIN (shudhu central domain) ============
Route::prefix(config('app.super_path'))->name('super.')->group(function () {
    Route::middleware('super:guest')->group(function () {
        Route::get('/login', [AuthController::class, 'create'])->name('login');
        Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
    });

    Route::middleware('super')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
        Route::get('/account', [AuthController::class, 'account'])->name('account');
        Route::put('/account', [AuthController::class, 'updateAccount'])->middleware('throttle:10,1')->name('account.update');

        Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
        Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');

        Route::get('/sms', [\App\Http\Controllers\Super\SmsController::class, 'index'])->name('sms.index');

        Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
        Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
        Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');
        Route::patch('/clients/{client}/status', [ClientController::class, 'status'])->name('clients.status');
        Route::post('/clients/{client}/renew', [ClientController::class, 'renew'])->name('clients.renew');
        Route::get('/clients/{client}/payments', [ClientController::class, 'payments'])->name('clients.payments');
        Route::put('/clients/{client}/password', [ClientController::class, 'password'])->name('clients.password');
        Route::post('/clients/{client}/open', [ClientController::class, 'open'])->name('clients.open');
    });
});

// Client er panel theke super admin e ferot
Route::get('/leave-client-view', [ClientController::class, 'leave'])->name('client-view.leave');
