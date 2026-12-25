<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SystemSettingController;
use App\Http\Middleware\RequireEmailVerificationIfEnabled;
use Illuminate\Support\Facades\Route;
use Inertia\EncryptHistoryMiddleware;

Route::middleware(['auth', EncryptHistoryMiddleware::class])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
    Route::redirect('settings/security', '/settings/profile')->name('security.edit');
});

Route::middleware(['auth', EncryptHistoryMiddleware::class, RequireEmailVerificationIfEnabled::class])->group(function () {
    Route::inertia('settings/appearance', 'settings/appearance')
        ->name('appearance.edit');

    Route::get('settings/system', [SystemSettingController::class, 'index'])
        ->name('settings.system.index');

    Route::get('settings/integrations', [SystemSettingController::class, 'integrations'])
        ->name('settings.integrations.index');

    Route::patch('settings/system', [SystemSettingController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('settings.system.update');
});
