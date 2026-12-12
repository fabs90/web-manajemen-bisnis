<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\UserVerificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])->name(
        'register',
    );

    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:register');

    Route::get('login', [
        AuthenticatedSessionController::class,
        'create',
    ])->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');

    Route::get('forgot-password', [
        PasswordResetLinkController::class,
        'create',
    ])->name('password.request');

    Route::post('forgot-password', [
        PasswordResetLinkController::class,
        'store',
    ])->name('password.email');

    Route::get('reset-password/{token}', [
        NewPasswordController::class,
        'create',
    ])->name('password.reset');

    Route::post('reset-password', [
        NewPasswordController::class,
        'store',
    ])->name('password.store');
});

Route::middleware('signed')->group(function () {
    Route::get('account-verification/verify/{user}/{hash}', [
        UserVerificationController::class,
        'showFromLink',
    ])->name('account-verification.link.show');

    Route::post('account-verification/verify/{user}/{hash}', [
        UserVerificationController::class,
        'verifyFromLink',
    ])->middleware('throttle:10,1')->name('account-verification.link.store');

    Route::post('account-verification/verify/{user}/{hash}/resend', [
        UserVerificationController::class,
        'resendFromLink',
    ])->middleware('throttle:5,1')->name('account-verification.link.resend');
});

Route::middleware('auth')->group(function () {
    Route::get('account-verification', [
        UserVerificationController::class,
        'show',
    ])->name('account-verification.show');

    Route::post('account-verification', [
        UserVerificationController::class,
        'verify',
    ])->name('account-verification.store');

    Route::post('account-verification/resend', [
        UserVerificationController::class,
        'regenerateOtp',
    ])->name('account-verification.resend');

    Route::get('reset-email', [
        UserVerificationController::class,
        'resetEmailView',
    ])->name('account-verification.reset-email');

    Route::post('reset-email', [
        UserVerificationController::class,
        'resetEmail',
    ])->name('account-verification.reset-email.store');

    Route::get('confirm-password', [
        ConfirmablePasswordController::class,
        'show',
    ])->name('password.confirm');

    Route::post('confirm-password', [
        ConfirmablePasswordController::class,
        'store',
    ]);

    Route::put('password', [PasswordController::class, 'update'])->name(
        'password.update',
    );

    Route::post('logout', [
        AuthenticatedSessionController::class,
        'destroy',
    ])->name('logout');
});
