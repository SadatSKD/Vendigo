<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\LowStockAlertController;
use App\Http\Controllers\ReplenishmentController;
use App\Http\Controllers\VendingMachineController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PlacementApplicationController;
use App\Http\Controllers\PlacementReviewController;
use App\Http\Controllers\MachineStockController;
use App\Http\Controllers\MachineCredentialController;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('dashboard');
    }
    return view('welcome');
})->name('home');


// A new host can save an incomplete draft before verifying their email.
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Legacy customer accounts can apply without changing their existing role.
    Route::middleware(RoleMiddleware::class . ':site_host,user')->group(function () {
        Route::get('/applications', [PlacementApplicationController::class, 'index'])->name('applications.index');
        Route::get('/applications/create', [PlacementApplicationController::class, 'create'])->name('applications.create');
        Route::post('/applications', [PlacementApplicationController::class, 'store'])->name('applications.store');
        Route::get('/applications/{application}', [PlacementApplicationController::class, 'show'])->name('applications.show');
        Route::get('/applications/{application}/edit', [PlacementApplicationController::class, 'edit'])->name('applications.edit');
        Route::patch('/applications/{application}', [PlacementApplicationController::class, 'update'])->name('applications.update');
        Route::post('/applications/{application}/withdraw', [PlacementApplicationController::class, 'withdraw'])->name('applications.withdraw');
        Route::post('/applications/{application}/submit', [PlacementApplicationController::class, 'submit'])
            ->middleware('throttle:5,1')->name('applications.submit');
    });
});

// Existing staff accounts predate verification. The public submission action requires it explicitly.
Route::middleware('auth')->group(function () {

    Route::get('/fleet-status', [DashboardController::class, 'fleet'])
        ->middleware(RoleMiddleware::class . ':admin,operator,replenisher,user')->name('fleet.index');
    Route::middleware(RoleMiddleware::class . ':admin,operator,replenisher')->group(function () {
        Route::get('/machines', [VendingMachineController::class, 'index'])->name('machines.index');
        Route::get('/machines/{machine}', [VendingMachineController::class, 'show'])->whereNumber('machine')->name('machines.show');
        Route::get('/machines/{machine}/stock/history', [MachineStockController::class, 'history'])->name('machines.stock.history');
    });
    Route::get('/my-stops', [DashboardController::class, 'stops'])
        ->middleware(RoleMiddleware::class . ':replenisher')->name('field.stops');

    Route::middleware(RoleMiddleware::class . ':admin,operator')->group(function () {
        Route::get('/placement-requests', [PlacementReviewController::class, 'index'])->name('placement.index');
        Route::get('/placement-requests/{application}', [PlacementReviewController::class, 'show'])->name('placement.show');
        Route::post('/placement-requests/{application}/review', [PlacementReviewController::class, 'review'])->name('placement.review');
        Route::post('/placement-requests/{application}/decision', [PlacementReviewController::class, 'decision'])->name('placement.decision');
        Route::post('/placement-requests/{application}/schedule', [PlacementReviewController::class, 'schedule'])->name('placement.schedule');
        Route::get('/low-stock-alerts', [LowStockAlertController::class, 'index'])->name('low-stock.index');
        Route::post('/low-stock-alerts/{alert}/acknowledge', [LowStockAlertController::class, 'acknowledge'])->name('low-stock.acknowledge');
        Route::get('/low-stock-alerts/thresholds', [LowStockAlertController::class, 'thresholds'])->name('low-stock.thresholds');
        Route::get('/low-stock-alerts/{alert}', [LowStockAlertController::class, 'show'])->name('low-stock.show');
        Route::post('/replenishments/generate', [ReplenishmentController::class, 'generate'])->name('replenishments.generate');
        Route::post('/replenishments/{replenishment}/assign', [ReplenishmentController::class, 'assign'])->name('replenishments.assign');
        Route::get('/replenishments/{replenishment}/plan', [ReplenishmentController::class, 'editPlan'])->name('replenishments.plan.edit');
        Route::patch('/replenishments/{replenishment}/plan', [ReplenishmentController::class, 'updatePlan'])->name('replenishments.plan.update');
        Route::post('/replenishments/{replenishment}/cancel', [ReplenishmentController::class, 'cancel'])->name('replenishments.cancel');
        Route::post('/replenishments/{replenishment}/retry', [ReplenishmentController::class, 'retry'])->name('replenishments.retry');
        Route::get('/machines/create', [VendingMachineController::class, 'create'])->name('machines.create');
        Route::post('/machines', [VendingMachineController::class, 'store'])->name('machines.store');
        Route::get('/machines/{machine}/edit', [VendingMachineController::class, 'edit'])->name('machines.edit');
        Route::patch('/machines/{machine}', [VendingMachineController::class, 'update'])->name('machines.update');
        Route::patch('/machines/{machine}/location', [VendingMachineController::class, 'updateLocation'])->name('machines.location.update');
        Route::patch('/machines/{machine}/image', [VendingMachineController::class, 'updateImage'])->name('machines.image.update');
        Route::get('/machines/{machine}/stock/edit', [MachineStockController::class, 'edit'])->name('machines.stock.edit');
        Route::post('/machines/{machine}/stock', [MachineStockController::class, 'update'])->name('machines.stock.update');
        Route::get('/replenishments', [ReplenishmentController::class, 'index'])->name('replenishments.index');
        Route::get('/replenishments/export', [ReplenishmentController::class, 'export'])->name('replenishments.export');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products/create', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{id}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{id}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{id}', [ProductController::class, 'destroy'])->name('products.destroy');
    });

    Route::middleware(RoleMiddleware::class . ':admin,operator,replenisher')->group(function () {
        Route::get('/replenishments/{replenishment}', [ReplenishmentController::class, 'show'])->name('replenishments.show');
        Route::post('/replenishments/{replenishment}/complete', [ReplenishmentController::class, 'complete'])->name('replenishments.complete');
        Route::post('/replenishments/{replenishment}/progress', [ReplenishmentController::class, 'saveProgress'])->name('replenishments.progress');
        Route::post('/replenishments/{replenishment}/travel-time', [ReplenishmentController::class, 'travelTime'])
            ->middleware('throttle:10,1')->name('replenishments.travel-time');
    });

    Route::post('/machines/{machine}/activate', [VendingMachineController::class, 'activate'])
        ->middleware(RoleMiddleware::class . ':admin')->name('machines.activate');
    Route::post('/machines/{machine}/deactivate', [VendingMachineController::class, 'deactivate'])
        ->middleware(RoleMiddleware::class . ':admin')->name('machines.deactivate');
    Route::post('/machines/{machine}/reactivate', [VendingMachineController::class, 'reactivate'])
        ->middleware(RoleMiddleware::class . ':admin')->name('machines.reactivate');
    Route::middleware(RoleMiddleware::class . ':admin')->group(function () {
        Route::put('/low-stock-alerts/thresholds', [LowStockAlertController::class, 'updateThresholds'])->name('low-stock.thresholds.update');
        Route::get('/machines/{machine}/credentials', [MachineCredentialController::class, 'index'])->name('machines.credentials.index');
        Route::post('/machines/{machine}/credentials', [MachineCredentialController::class, 'store'])->name('machines.credentials.store');
        Route::post('/machines/{machine}/credentials/{credential}/revoke', [MachineCredentialController::class, 'revoke'])->name('machines.credentials.revoke');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', RoleMiddleware::class . ':user'])->group(function () {
    Route::get('/products/{id}/purchase', [ProductController::class, 'purchaseView'])->name('products.purchaseView');
    Route::post('/products/{id}/purchase', [ProductController::class, 'purchase'])->name('products.purchase');
});

Route::middleware(['auth', RoleMiddleware::class . ':admin'])->group(function () {
    // New transaction routes
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
});

require __DIR__ . '/auth.php';
require __DIR__ . '/assistant.php';
