<?php

use App\Http\Controllers\Admin\AdminLoginController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('admin/login', [AdminLoginController::class, 'create'])
        ->name('admin.login');

    Route::post('admin/login', [AdminLoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('admin.login.store');

    Route::get('login/superadmin', [AdminLoginController::class, 'create'])
        ->name('superadmin.login');

    Route::post('login/superadmin', [AdminLoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('superadmin.store');
});

Route::middleware('auth')->group(function () {
    Route::post('admin/logout', [AdminLoginController::class, 'destroy'])
        ->name('admin.logout');
});
