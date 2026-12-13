<?php

use App\Http\Controllers\People\AdvanceController;
use App\Http\Controllers\People\AttendanceController;
use App\Http\Controllers\People\DepartmentController;
use App\Http\Controllers\People\DesignationController;
use App\Http\Controllers\People\LeaveController;
use App\Http\Controllers\People\MySalaryController;
use App\Http\Controllers\People\PenaltyController;
use App\Http\Controllers\People\RestrictionRuleController;
use App\Http\Controllers\People\RoleController;
use App\Http\Controllers\People\SalaryController;
use App\Http\Controllers\People\SecurityDepositController;
use App\Http\Controllers\People\TeamSalaryController;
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

Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');

Route::crud('leaves', LeaveController::class);
Route::post('leaves/{id}/decide', [LeaveController::class, 'decide'])->whereNumber('id')->name('leaves.decide');

Route::crud('restrictions', RestrictionRuleController::class);
Route::crud('penalties', PenaltyController::class);
Route::post('penalties/{id}/cancel', [PenaltyController::class, 'cancel'])->whereNumber('id')->name('penalties.cancel');
Route::get('penalties/{id}/relief', [PenaltyController::class, 'relief'])->whereNumber('id')->name('penalties.relief');
Route::put('penalties/{id}/relief', [PenaltyController::class, 'saveRelief'])->whereNumber('id')->name('penalties.relief.save');

Route::crud('securities', SecurityDepositController::class, ['only' => ['index', 'edit', 'update']]);
Route::crud('advances', AdvanceController::class);

Route::crud('salaries', SalaryController::class, ['only' => ['index', 'create', 'store', 'show', 'delete', 'destroy']]);
Route::post('salaries/preview', [SalaryController::class, 'preview'])->name('salaries.preview');
Route::get('salaries/{id}/print', [SalaryController::class, 'print'])->whereNumber('id')->name('salaries.print');

Route::get('my-salary', [MySalaryController::class, 'index'])->name('my-salary.index');
Route::get('my-salary/{id}', [MySalaryController::class, 'show'])->whereNumber('id')->name('my-salary.show');
Route::get('my-salary/{id}/print', [MySalaryController::class, 'print'])->whereNumber('id')->name('my-salary.print');
Route::get('team-salary', [TeamSalaryController::class, 'index'])->name('team-salary.index');
