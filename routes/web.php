<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('customers.index'));

Route::middleware('can:view-customer-reports')->group(function (): void {
    Route::get('/customers/report', [CustomerReportController::class, 'index'])->name('customers.report.index');
    Route::get('/customers/report/export', [CustomerReportController::class, 'export'])->name('customers.report.export');
});

Route::resource('customers', CustomerController::class)->except(['show']);
