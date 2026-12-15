<?php

use App\Http\Controllers\Finance\BankAccountController;
use App\Http\Controllers\Finance\BankImportController;
use App\Http\Controllers\Finance\BankLineController;
use App\Http\Controllers\Finance\BankSupplierPaymentController;
use App\Http\Controllers\Finance\BankWithdrawalController;
use App\Http\Controllers\Finance\ExchangeRateController;
use App\Http\Controllers\Finance\LedgerController;
use App\Http\Controllers\Finance\ReconciliationController;
use App\Http\Controllers\Finance\SupplierAdjustmentController;
use App\Http\Controllers\Finance\SupplierCostController;
use App\Http\Controllers\Finance\SupplierPaymentController;
use App\Http\Controllers\Finance\WeeklyCostController;
use Illuminate\Support\Facades\Route;

/*
| C. Finance. Loaded inside the guarded group (web + auth + app) with the
| "finance." name prefix. Every route name must resolve in config/permissions.php.
*/

Route::get('rates', [ExchangeRateController::class, 'index'])->name('rates.index');
Route::get('rates/create', [ExchangeRateController::class, 'create'])->name('rates.create');
Route::post('rates', [ExchangeRateController::class, 'store'])->name('rates.store');
Route::post('rates/currencies', [ExchangeRateController::class, 'currency'])->name('rates.currency');

// Supplier ledger
Route::get('ledger', [LedgerController::class, 'index'])->name('ledger.index');
Route::get('ledger/pdf', [LedgerController::class, 'pdf'])->name('ledger.pdf');
Route::get('ledger/weekly', [WeeklyCostController::class, 'index'])->name('ledger.weekly');
Route::post('ledger/weekly/pay', [WeeklyCostController::class, 'pay'])->name('ledger.weekly-pay');
Route::get('ledger/{supplier}', [LedgerController::class, 'statement'])->whereNumber('supplier')->name('ledger.statement');
Route::post('ledger/{supplier}/pay', [LedgerController::class, 'pay'])->whereNumber('supplier')->name('ledger.statement-pay');
Route::get('ledger/{supplier}/excel', [LedgerController::class, 'excel'])->whereNumber('supplier')->name('ledger.excel');
$ledgerActions = ['only' => ['create', 'store', 'edit', 'update', 'delete', 'destroy']];
Route::crud('ledger-payments', SupplierPaymentController::class, $ledgerActions);
Route::crud('ledger-costs', SupplierCostController::class, $ledgerActions);
Route::crud('ledger-adjustments', SupplierAdjustmentController::class, $ledgerActions);

// Bank reconciliation
Route::get('reconciliation', [ReconciliationController::class, 'index'])->name('reconciliation.index');
Route::get('reconciliation/report', [ReconciliationController::class, 'report'])->name('reconciliation.report');
Route::get('reconciliation/report/pdf', [ReconciliationController::class, 'reportPdf'])->name('reconciliation.report-pdf');
Route::crud('bank-accounts', BankAccountController::class);
Route::crud('bank-imports', BankImportController::class, ['only' => ['create', 'store', 'delete', 'destroy']]);
Route::post('bank-imports/preview', [BankImportController::class, 'preview'])->name('bank-imports.preview');
Route::crud('bank-lines', BankLineController::class, ['only' => ['create', 'store', 'delete', 'destroy']]);
Route::crud('bank-withdrawals', BankWithdrawalController::class, ['only' => ['create', 'store']]);
Route::crud('bank-supplier-payments', BankSupplierPaymentController::class, ['only' => ['create', 'store']]);
Route::post('bank-lines/{id}/match', [BankLineController::class, 'match'])->whereNumber('id')->name('bank-lines.match');
Route::post('bank-lines/{id}/unmatch', [BankLineController::class, 'unmatch'])->whereNumber('id')->name('bank-lines.unmatch');
Route::post('bank-lines/{id}/dispute', [BankLineController::class, 'dispute'])->whereNumber('id')->name('bank-lines.dispute');
