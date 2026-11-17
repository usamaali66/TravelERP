<?php

use App\Http\Controllers\Sales\AirlineController;
use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\SupplierController;
use Illuminate\Support\Facades\Route;

/*
| A. Flight sales. Loaded inside the guarded group (web + auth + app) with the
| "sales." name prefix. Every route name must resolve in config/permissions.php.
*/

$standard = ['index', 'export', 'create', 'store', 'edit', 'update', 'delete', 'destroy'];

Route::crud('suppliers', SupplierController::class, ['only' => $standard]);
Route::crud('airlines', AirlineController::class, ['only' => $standard]);

Route::get('customers/suggest', [CustomerController::class, 'suggest'])->name('customers.suggest');
Route::crud('customers', CustomerController::class, ['only' => [...$standard, 'show']]);
