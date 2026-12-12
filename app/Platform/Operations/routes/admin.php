<?php

use App\Platform\Operations\Http\Admin\ActiveDatabaseConnectionController;
use App\Platform\Operations\Http\Admin\AdminDashboardController;
use App\Platform\Operations\Http\Admin\DatabaseMigrationController;
use Illuminate\Support\Facades\Route;

Route::get('dashboard', [AdminDashboardController::class, 'index']);
Route::get('active-database', [AdminDashboardController::class, 'database'])->middleware('not-managed');

Route::middleware(['not-managed', 'throttle:6,1,database-migration'])->prefix('database-migration')->group(function () {
    Route::get('/', [DatabaseMigrationController::class, 'status']);
    Route::post('connection', [DatabaseMigrationController::class, 'connection']);
    Route::post('validate', [DatabaseMigrationController::class, 'validateMigration']);
    Route::post('execute', [DatabaseMigrationController::class, 'execute']);
});

Route::middleware(['not-managed', 'throttle:6,1,active-database'])->prefix('active-database')->group(function () {
    Route::post('test', [ActiveDatabaseConnectionController::class, 'test']);
    Route::post('change', [ActiveDatabaseConnectionController::class, 'change']);
    Route::post('restore', [ActiveDatabaseConnectionController::class, 'restore']);
});
