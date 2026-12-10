<?php

use App\Http\Controllers\ApiProductController;
use App\Http\Controllers\ApiTransactionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ApiMachineStockController;
use App\Http\Middleware\MachineTokenMiddleware;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/login', [AuthController::class, 'login']);

// Device credentials are separate from human Sanctum tokens and identify one machine.
Route::prefix('v1/machine')->middleware(MachineTokenMiddleware::class)->group(function () {
    Route::post('/stock-reports', [ApiMachineStockController::class, 'store']);
    Route::post('/heartbeat', [ApiMachineStockController::class, 'heartbeat']);
});

Route::middleware('auth:sanctum')->group(function () {
    // Auth routes
    Route::post('/logout', [AuthController::class, 'logout']);

    // Product API Routes
    Route::prefix('products')->group(function () {
        Route::middleware(['abilities:purchase:false,crud:true'])->group(function () {
            Route::get('/', [ApiProductController::class, 'apiIndex']);
            Route::get('/{id}', [ApiProductController::class, 'apiShow']);
            Route::post('/', [ApiProductController::class, 'apiStore']);
            Route::put('/{id}', [ApiProductController::class, 'apiUpdate']);
            Route::delete('/{id}', [ApiProductController::class, 'apiDestroy']);
        });

        Route::post('/{id}/purchase', [ApiProductController::class, 'apiPurchase'])->middleware(['abilities:purchase:true,crud:false']);
    });

    // Transaction API Routes
    Route::prefix('transactions')->group(function () {
        Route::middleware(['abilities:purchase:false,crud:true'])->group(function () {
            Route::get('/', [ApiTransactionController::class, 'apiIndex']);
            Route::get('/{id}', [ApiTransactionController::class, 'apiShow']);
        });
    });
});
