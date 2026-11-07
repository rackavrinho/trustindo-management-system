<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::get('ai', [WorkspaceController::class, 'ai'])->name('workspace.ai');
    Route::get('perusahaan/profil', [WorkspaceController::class, 'company'])->name('workspace.company');
    Route::put('perusahaan/profil', [WorkspaceController::class, 'updateCompany'])->middleware('throttle:10,1')->name('workspace.company.update');
    Route::get('dokumen/template', [WorkspaceController::class, 'templates'])->name('workspace.templates');
    Route::get('dokumen/template/{template}', [WorkspaceController::class, 'template'])->whereNumber('template')->name('workspace.template');
    Route::put('dokumen/template/{template}', [WorkspaceController::class, 'updateTemplate'])->whereNumber('template')->middleware('throttle:10,1')->name('workspace.template.update');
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
    Route::post('/sales/customers', [CustomerController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('sales.customers.store');
    Route::get('/sales/customers', [CustomerController::class, 'index'])
        ->name('sales.customers.index');
    Route::get('/sales/customers/{customer}', [CustomerController::class, 'show'])
        ->whereNumber('customer')
        ->name('sales.customers.show');
    Route::patch('sales/customers/{customer}', [CustomerController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('sales.customers.update');
});

require __DIR__.'/settings.php';
