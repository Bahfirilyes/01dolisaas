<?php

use App\Http\Controllers\AdminApi\AccountController;
use App\Http\Controllers\AdminApi\SettingsController;
use App\Http\Middleware\AdminApiToken;
use App\Http\Middleware\UseGamme;
use Illuminate\Support\Facades\Route;

// API d'administration : appelée par l'admin central 01Solutions (jeton ADMIN_API_TOKEN).
// Une gamme = un produit de l'admin central : /api/admin/resto/..., /api/admin/superette/...
Route::prefix('admin/{gamme}')->middleware([AdminApiToken::class, UseGamme::class])->group(function () {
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
