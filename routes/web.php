<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::post('/settings/users', [UserManagementController::class, 'store'])
        ->name('settings.users.store');
    Route::get('/settings/users', [UserManagementController::class, 'index'])
        ->name('settings.users.index');
    Route::get('/settings/users/{user}', [UserManagementController::class, 'show'])
        ->name('settings.users.show');
    Route::put('/settings/users/{user}', [UserManagementController::class, 'update'])
        ->name('settings.users.update');
    Route::patch('/settings/users/{user}/deactivate', [UserManagementController::class, 'deactivate'])
        ->name('settings.users.deactivate');
    Route::patch('/settings/users/{user}/reactivate', [UserManagementController::class, 'reactivate'])
        ->name('settings.users.reactivate');
    Route::get('/settings/audit-logs', [AuditLogController::class, 'index'])
        ->name('settings.audit-logs.index');
    Route::get('/settings/audit-logs/{auditLog}', [AuditLogController::class, 'show'])
        ->name('settings.audit-logs.show');
});

require __DIR__.'/settings.php';
