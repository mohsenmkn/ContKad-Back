<?php

use Illuminate\Support\Facades\Route;
use Modules\ContractWorkflow\App\Http\Controllers\ContractWorkflowController;

Route::prefix('contractor/auth')->middleware('throttle:5,1')->group(function () {
    Route::post('/send-otp', [ContractWorkflowController::class, 'sendOtp']);
    Route::post('/verify-otp', [ContractWorkflowController::class, 'verifyOtp']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/contractor/me', [ContractWorkflowController::class, 'contractorMe']);
    Route::post('/contractor/logout', [ContractWorkflowController::class, 'logoutContractor']);
    Route::get('/applications/mine', [ContractWorkflowController::class, 'mine']);
    Route::put('/applications/mine', [ContractWorkflowController::class, 'saveMine']);
    Route::post('/applications/mine/documents', [ContractWorkflowController::class, 'uploadDocument']);
    Route::post('/applications/mine/submit', [ContractWorkflowController::class, 'submitMine']);
    Route::post('/applications/mine/corrections', [ContractWorkflowController::class, 'submitCorrections']);
    Route::post('/applications/mine/bank-correction', [ContractWorkflowController::class, 'submitBankCorrection']);
    Route::get('/applications/{application}/signature/{stage}', [ContractWorkflowController::class, 'downloadSignature']);
    Route::get('/applications/{application}/contract', [ContractWorkflowController::class, 'signedContract']);
    Route::get('/documents/{document}/download', [ContractWorkflowController::class, 'downloadDocument']);

    Route::get('/sites', [ContractWorkflowController::class, 'sites']);
    Route::post('/sites', [ContractWorkflowController::class, 'createSite'])->middleware('permission:contractworkflow.sites.manage');

});

Route::middleware(['auth:sanctum', 'user.can_login'])->group(function () {
    Route::get('/letterhead', [ContractWorkflowController::class, 'letterhead'])->middleware('permission:system_settings.manage');
    Route::post('/letterhead', [ContractWorkflowController::class, 'saveLetterhead'])->middleware('permission:system_settings.manage');
    Route::get('/employer-contracts', [ContractWorkflowController::class, 'employerContracts'])->middleware('permission:contractworkflow.transport.review|contractworkflow.sites.manage');
    Route::post('/employer-contracts', [ContractWorkflowController::class, 'createEmployerContract'])->middleware('permission:contractworkflow.sites.manage');
    Route::get('/applications/management', [ContractWorkflowController::class, 'managementApplications'])->middleware('permission:users.read');
    Route::get('/applications/management/{application}', [ContractWorkflowController::class, 'managementApplication'])->middleware('permission:users.read');
    Route::get('/documents/{document}/preview', [ContractWorkflowController::class, 'previewDocument'])->middleware('permission:users.read');
    Route::get('/transport/queue', [ContractWorkflowController::class, 'transportQueue'])->middleware('permission:contractworkflow.transport.review');
    Route::post('/applications/{application}/transport-review', [ContractWorkflowController::class, 'transportReview'])->middleware('permission:contractworkflow.transport.review');

    Route::get('/safety/queue', [ContractWorkflowController::class, 'safetyQueue'])->middleware('permission:contractworkflow.safety.review');
    Route::get('/safety/checklist/{vehicleType}', [ContractWorkflowController::class, 'checklist'])->middleware('permission:contractworkflow.safety.review');
    Route::middleware('permission:contractworkflow.safety.checklist.manage')->group(function () {
        Route::get('/safety/checklists', [ContractWorkflowController::class, 'checklistDefinitions']);
        Route::post('/safety/checklists/{vehicleType}', [ContractWorkflowController::class, 'createChecklistItem']);
        Route::put('/safety/checklists/{vehicleType}/{itemKey}', [ContractWorkflowController::class, 'updateChecklistItem']);
        Route::delete('/safety/checklists/{vehicleType}/{itemKey}', [ContractWorkflowController::class, 'deleteChecklistItem']);
    });
    Route::post('/applications/{application}/safety-review', [ContractWorkflowController::class, 'safetyReview'])->middleware('permission:contractworkflow.safety.review');
    foreach (['legal' => 'legal.review', 'finance' => 'finance.review', 'hr' => 'hr.review', 'ceo' => 'ceo.sign'] as $stage => $permission) {
        Route::get('/'.$stage.'/queue', [ContractWorkflowController::class, 'departmentQueue'])->defaults('stage', $stage)->middleware('permission:contractworkflow.'.$permission);
        Route::post('/applications/{application}/'.$stage.'-action', [ContractWorkflowController::class, 'departmentAction'])->defaults('stage', $stage)->middleware('permission:contractworkflow.'.$permission);
    }
});
