<?php

use App\Http\Controllers\Api\AdminAgencyController;
use App\Http\Controllers\Api\AgencySettingsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatTestController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\ContractFileController;
use App\Http\Controllers\Api\ContractUploadController;
use App\Http\Controllers\Api\GuarantorController;
use App\Http\Controllers\Api\LiquidationController;
use App\Http\Controllers\Api\MaintenanceController;
use App\Http\Controllers\Api\OwnerController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PropertyController;
use App\Http\Controllers\Api\PublicAgencyController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\TenantController;
use Illuminate\Support\Facades\Route;

// Rutas públicas (autenticación y branding/portal por dominio propio)
Route::post('/login', [AuthController::class, 'login']);
Route::get('/public/agency', [PublicAgencyController::class, 'show'])->middleware('public.agency');
Route::get('/public/agencies/{agency}/logo', [PublicAgencyController::class, 'logo']);

Route::middleware(['auth:sanctum', 'not.banned', 'agency.context'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Rutas de negocio aisladas por inmobiliaria (fail-closed: requieren AgencyContext)
    Route::middleware('require.agency')->group(function () {
        Route::get('/agency/settings', [AgencySettingsController::class, 'show']);
        Route::post('/agency/settings', [AgencySettingsController::class, 'update']);
        Route::put('/agency/settings', [AgencySettingsController::class, 'update']);

        Route::apiResource('owners', OwnerController::class);
        Route::apiResource('properties', PropertyController::class);
        Route::apiResource('tenants', TenantController::class);
        Route::apiResource('contracts', ContractController::class);
        Route::post('/contracts/upload', [ContractUploadController::class, 'upload']);
        Route::post('/contracts/smart-save', [ContractUploadController::class, 'smartSave']);
        Route::get('/contracts/{contract}/file', [ContractFileController::class, 'show']);
        Route::post('/chat', [ChatTestController::class, 'chat']);
        Route::post('/chat/parse-text', [ChatTestController::class, 'parseText']);
        Route::get('/chat/providers', [ChatTestController::class, 'getProviders']);
        Route::apiResource('payments', PaymentController::class);
        Route::apiResource('maintenances', MaintenanceController::class);
        Route::apiResource('guarantors', GuarantorController::class);
        Route::post('/liquidations/send-email', [LiquidationController::class, 'sendEmail']);
        Route::apiResource('liquidations', LiquidationController::class);
        Route::get('/reports/cash-flow', [ReportController::class, 'cashFlow']);
        Route::get('/reports/alerts', [ReportController::class, 'alerts']);
        Route::get('/reports/liquidation/{owner_id}', [ReportController::class, 'liquidation']);
    });

    // Panel de plataforma (solo SuperAdmin)
    Route::prefix('admin')->middleware('super.admin')->group(function () {
        Route::get('/agencies', [AdminAgencyController::class, 'index']);
        Route::post('/agencies', [AdminAgencyController::class, 'store']);
        Route::get('/agencies/{agency}', [AdminAgencyController::class, 'show']);
        Route::put('/agencies/{agency}', [AdminAgencyController::class, 'update']);
        Route::post('/agencies/{agency}/suspend', [AdminAgencyController::class, 'suspend']);
        Route::post('/agencies/{agency}/activate', [AdminAgencyController::class, 'activate']);
        Route::get('/agencies/{agency}/payments', [AdminAgencyController::class, 'payments']);
        Route::post('/agencies/{agency}/payments', [AdminAgencyController::class, 'storePayment']);
        Route::delete('/agencies/{agency}/payments/{payment}', [AdminAgencyController::class, 'destroyPayment']);
        Route::post('/agencies/{agency}/domains', [AdminAgencyController::class, 'addDomain']);
        Route::delete('/agencies/{agency}/domains/{domain}', [AdminAgencyController::class, 'removeDomain']);
        Route::get('/agencies/{agency}/users', [AdminAgencyController::class, 'users']);
        Route::post('/agencies/{agency}/users', [AdminAgencyController::class, 'storeUser']);
        Route::post('/agencies/{agency}/users/{user}/toggle-ban', [AdminAgencyController::class, 'toggleUserBan']);
        Route::get('/agencies/{agency}/sessions', [AdminAgencyController::class, 'sessions']);
    });
});
