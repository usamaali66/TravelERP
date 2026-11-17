<?php

use App\Http\Controllers\People\DepartmentController;
use App\Http\Controllers\People\DesignationController;
use App\Http\Controllers\People\RoleController;
use App\Http\Controllers\People\UserController;
use Illuminate\Support\Facades\Route;

/*
| B. People and payroll. Loaded inside the guarded group (web + auth + app) with the
| "people." name prefix. Every route name must resolve in config/permissions.php.
*/

Route::crud('roles', RoleController::class);

Route::crud('users', UserController::class, ['only' => ['index', 'create', 'store', 'show', 'edit', 'update', 'delete', 'destroy']]);
Route::post('users/{id}/toggle', [UserController::class, 'toggle'])->whereNumber('id')->name('users.toggle');
Route::post('users/{id}/password', [UserController::class, 'password'])->whereNumber('id')->name('users.password');

Route::crud('departments', DepartmentController::class);
Route::crud('designations', DesignationController::class);
