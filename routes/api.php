<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientRegistrationController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\ReportController;

// Authentication
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

// A client registers its counter with the master it mirrors. The launcher calls
// this once; the credentials in the body are checked against the master.
Route::post('/clients/register', [ClientRegistrationController::class, 'register'])
    ->middleware('throttle:10,1');

// The counters of the shop, so the setup of a counter can pick one instead of
// always allocating a new one. The launcher asks this with the credentials
// of somebody who may add counters to the shop.
Route::post('/clients/tills', [ClientRegistrationController::class, 'tills'])
    ->middleware('throttle:10,1');

// Public health check
Route::get('/sync/health', [SyncController::class, 'healthCheck']);

// Sync endpoints (authenticated)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/sync/verify', [SyncController::class, 'verify'])
        ->middleware('pos.sync-client');
    Route::get('/sync', [SyncController::class, 'fetch'])
        ->middleware('pos.sync-client');
    Route::post('/sync/sales', [SyncController::class, 'pushSales'])
        ->middleware('pos.sync-client');
    Route::post('/sync/contacts', [SyncController::class, 'pushContacts'])
        ->middleware('pos.sync-client');

    // The change feed: what changed on the master since the counter's last
    // round.
    Route::get('/sync/changes', [SyncController::class, 'changes'])
        ->middleware('pos.sync-client');

    // The cash movements a counter made while the master was out of reach.
    Route::post('/sync/cash-logs', [SyncController::class, 'pushCashLogs'])
        ->middleware('pos.sync-client');

    Route::post('/sync/shifts', [SyncController::class, 'pushShifts'])
        ->middleware('pos.sync-client');

    Route::post('/sync/held-carts', [SyncController::class, 'pushHeldCarts'])
        ->middleware('pos.sync-client');

    Route::post('/sync/loyalty-transactions', [SyncController::class, 'pushLoyaltyTransactions'])
        ->middleware('pos.sync-client');

    // The pictures of the products.
    Route::get('/sync/files', [SyncController::class, 'files'])
        ->middleware('pos.sync-client');
    Route::get('/sync/file', [SyncController::class, 'file'])
        ->middleware('pos.sync-client');
});

// Sales endpoint (authenticated) - handles both API and Inertia
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/sales', [SaleController::class, 'index']);
    Route::get('/sales/{id}/receipt', [SaleController::class, 'receipt']);
    Route::post('/getorderdetails/{type}', [ReportController::class, 'viewOrderDetails']);
});

// Get authenticated user
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
