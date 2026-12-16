<?php

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\LookupController;
use App\Http\Controllers\Admin\SettingController;
use Illuminate\Support\Facades\Route;

/*
| C. Control: audit trail, settings, lookups. Loaded inside the guarded group
| (web + auth + app) with the "admin." name prefix.
*/

Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
Route::get('settings/edit', [SettingController::class, 'edit'])->name('settings.edit');
Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
Route::post('settings/test-mail', [SettingController::class, 'testMail'])->name('settings.mail-test');

Route::post('lookups/reorder', [LookupController::class, 'reorder'])->name('lookups.reorder');
Route::crud('lookups', LookupController::class);

// Audit trail: read-only (GET routes only).
Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
Route::get('audit/archive', [AuditController::class, 'archive'])->name('audit.archive');
Route::get('audit/export', [AuditController::class, 'export'])->name('audit.export');
