<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetCodeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('admin/login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('admin/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:20,1')   // brute-force / credential-stuffing ke dhimaye dey
        ->name('login.store');

    // Forgot password (email code)
    Route::get('admin/forgot-password', [PasswordResetCodeController::class, 'create'])->name('password.request');
    Route::post('admin/forgot-password', [PasswordResetCodeController::class, 'send'])->middleware('throttle:6,1')->name('password.email');
    Route::post('admin/reset-password', [PasswordResetCodeController::class, 'reset'])->middleware('throttle:10,1')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});