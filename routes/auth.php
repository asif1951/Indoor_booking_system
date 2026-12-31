<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetCodeController;
use Illuminate\Support\Facades\Route;

// 🔒 Login URL .env theke ashe (gopon rakha jay); purono /admin/login tokhon 404
$loginPath = config('app.admin_login_path');

Route::middleware('guest')->group(function () use ($loginPath) {
    Route::get($loginPath, [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post($loginPath, [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:20,1,login')   // brute-force / credential-stuffing ke dhimaye dey
        ->name('login.store');

    // Forgot password (email code)
    Route::get($loginPath . '/forgot-password', [PasswordResetCodeController::class, 'create'])->name('password.request');
    Route::post($loginPath . '/forgot-password', [PasswordResetCodeController::class, 'send'])->middleware('throttle:6,1,code')->name('password.email');
    Route::post($loginPath . '/reset-password', [PasswordResetCodeController::class, 'reset'])->middleware('throttle:10,1,reset')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
require __DIR__.'/super.php';
