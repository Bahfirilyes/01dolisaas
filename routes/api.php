<?php

use App\Http\Controllers\AdminApi\AccountController;
use App\Http\Controllers\AdminApi\SettingsController;
use App\Http\Middleware\AdminApiToken;
use Illuminate\Support\Facades\Route;

// API d'administration : appelée par l'admin central 01Solutions (jeton ADMIN_API_TOKEN)
Route::prefix('admin')->middleware(AdminApiToken::class)->group(function () {
    Route::get('meta', [AccountController::class, 'meta']);
    Route::get('accounts', [AccountController::class, 'index']);
    Route::post('accounts', [AccountController::class, 'store']);
    Route::get('accounts/{instance}', [AccountController::class, 'show']);
    Route::put('accounts/{instance}', [AccountController::class, 'update']);
    Route::post('accounts/{instance}/extend', [AccountController::class, 'extend']);
    Route::post('accounts/{instance}/password', [AccountController::class, 'resetPassword']);
    Route::post('accounts/{instance}/impersonate', [AccountController::class, 'impersonate']);
    Route::delete('accounts/{instance}', [AccountController::class, 'destroy']);

    Route::get('settings', [SettingsController::class, 'show']);
    Route::put('settings', [SettingsController::class, 'update']);
    Route::post('settings/test-mail', [SettingsController::class, 'testMail']);
    Route::post('reminders', [SettingsController::class, 'runReminders']);
});
