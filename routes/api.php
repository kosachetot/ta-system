<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IncomingRequestController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\MyRequestController;
use App\Http\Controllers\TaFormController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Any logged-in employee: file and track their own requests
    Route::get('/my-requests', [MyRequestController::class, 'index']);
    Route::get('/my-requests/notifications', [MyRequestController::class, 'notifications']); // before {serviceRequest}
    Route::post('/my-requests', [MyRequestController::class, 'store']);
    Route::get('/my-requests/{serviceRequest}', [MyRequestController::class, 'show']);
    Route::post('/my-requests/{serviceRequest}/cancel', [MyRequestController::class, 'cancel']);
    // After ICT presses Complete: "Yes, it's fixed" / "Not yet", or "Report a problem" after an auto-confirm
    Route::post('/my-requests/{serviceRequest}/confirm', [MyRequestController::class, 'confirm']);
    Route::post('/my-requests/{serviceRequest}/reject', [MyRequestController::class, 'reject']);
    Route::post('/my-requests/{serviceRequest}/report-problem', [MyRequestController::class, 'reportProblem']);
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show']); // owner or ICT only

    // ICT staff only (HRIS section = ICT unit, see config/ta.php)
    Route::middleware('ict')->group(function () {
        Route::get('/ta-forms/next-number', [TaFormController::class, 'nextNumber']);
        Route::post('/ta-forms/{taForm}/convert', [TaFormController::class, 'convert']);
        Route::post('/ta-forms/{taForm}/start', [TaFormController::class, 'start']);
        Route::post('/ta-forms/{taForm}/complete', [TaFormController::class, 'complete']);
        Route::get('/ta-forms/{taForm}/pdf', [TaFormController::class, 'pdf']);
        Route::apiResource('ta-forms', TaFormController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

        Route::get('/incoming-requests', [IncomingRequestController::class, 'index']);
        Route::get('/incoming-requests/{serviceRequest}', [IncomingRequestController::class, 'show']);

        Route::get('/divisions', [LookupController::class, 'divisions']);
        Route::get('/sections', [LookupController::class, 'sections']);
        Route::get('/form-data', [LookupController::class, 'formData']);
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
        Route::get('/employees', [LookupController::class, 'employees']);
    });
});
