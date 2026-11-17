<?php

use App\Http\Controllers\Finance\ExchangeRateController;
use Illuminate\Support\Facades\Route;

/*
| C. Finance. Loaded inside the guarded group (web + auth + app) with the
| "finance." name prefix. Every route name must resolve in config/permissions.php.
*/

Route::get('rates', [ExchangeRateController::class, 'index'])->name('rates.index');
Route::get('rates/create', [ExchangeRateController::class, 'create'])->name('rates.create');
Route::post('rates', [ExchangeRateController::class, 'store'])->name('rates.store');
Route::post('rates/currencies', [ExchangeRateController::class, 'currency'])->name('rates.currency');
