<?php

use App\Http\Controllers\Api\AnalyticsReportController;
use App\Http\Controllers\Api\ArchiveController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BrandingController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DispositionController;
use App\Http\Controllers\Api\IncomingLetterController;
use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\LicenseController;
use App\Http\Controllers\Api\MasterConfigController;
use App\Http\Controllers\Api\OutgoingLetterController;
use App\Http\Controllers\Api\UnitController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WaWebhookController;
use Illuminate\Support\Facades\Route;

// Public authentication, branding, magic link, QR verification & 2-way WA webhook endpoints
Route::get('/branding', [BrandingController::class, 'show']);
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::get('/magic/{token}', [AuthController::class, 'magicLogin'])->middleware('throttle:10,1');
Route::get('/verify/{token}', [OutgoingLetterController::class, 'verifyQr'])->middleware('throttle:30,1');
Route::post('/webhooks/waresponder', [WaWebhookController::class, 'handle'])->middleware('throttle:120,1');

Route::middleware(['auth:sanctum', 'magic.scope'])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/profile', [AuthController::class, 'updateProfile']);
    Route::delete('/auth/profile/avatar', [AuthController::class, 'deleteAvatar']);
    Route::get('/mobile/summary', [BrandingController::class, 'mobileSummary']);

    // Reference options for authenticated users
    Route::get('/units', [UnitController::class, 'index']);
    Route::get('/users/options', [UserController::class, 'options']);
    Route::get('/classifications', [MasterConfigController::class, 'classifications']);
    Route::get('/templates', [MasterConfigController::class, 'templates']);

    // Contacts (TU, Sekretaris, Unit User, Super Admin)
    Route::get('/contact-categories', [ContactController::class, 'categories']);
    Route::get('/contacts', [ContactController::class, 'index']);
    Route::post('/contacts', [ContactController::class, 'store'])
        ->middleware('role:super_admin,tu,sekretaris,unit_user');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])
        ->middleware('role:super_admin,tu,sekretaris');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])
        ->middleware('role:super_admin,tu');

    // Templates & Letterhead management
    Route::get('/letterhead', [MasterConfigController::class, 'letterhead']);
    Route::post('/letterhead', [MasterConfigController::class, 'updateLetterhead'])
        ->middleware('role:super_admin,tu');
    Route::post('/templates', [MasterConfigController::class, 'storeTemplate'])
        ->middleware('role:super_admin,tu');
    Route::put('/templates/{letterTemplate}', [MasterConfigController::class, 'updateTemplate'])
        ->middleware('role:super_admin,tu');
    Route::delete('/templates/{letterTemplate}', [MasterConfigController::class, 'destroyTemplate'])
        ->middleware('role:super_admin,tu');

    // Incoming Correspondence & Unit Tracking
    Route::get('/incoming', [IncomingLetterController::class, 'index']);
    Route::get('/incoming/{correspondence}', [IncomingLetterController::class, 'show']);
    Route::get('/incoming/{correspondence}/timeline', [IncomingLetterController::class, 'timeline']);
    Route::get('/incoming/{correspondence}/signed-url', [IncomingLetterController::class, 'signedUrl']);

    Route::middleware('role:super_admin,tu,sekretaris')->group(function () {
        Route::post('/incoming', [IncomingLetterController::class, 'store']);
        Route::match(['put', 'post'], '/incoming/{correspondence}', [IncomingLetterController::class, 'update']);
        Route::post('/incoming/{correspondence}/submit', [IncomingLetterController::class, 'submit']);
    });

    // Dispositions & Follow-Up
    Route::get('/dispositions', [DispositionController::class, 'index']);
    Route::post('/incoming/{correspondence}/dispositions', [DispositionController::class, 'store']);
    Route::patch('/dispositions/{disposition}/acknowledge', [DispositionController::class, 'acknowledge']);
    Route::post('/dispositions/{disposition}/follow-ups', [DispositionController::class, 'addFollowUp']);
    Route::post('/dispositions/{disposition}/verify', [DispositionController::class, 'verify'])
        ->middleware('role:super_admin,pimpinan,tu');

    // Outgoing Correspondence, Approval Workflow & External Distribution
    Route::get('/outgoing', [OutgoingLetterController::class, 'index']);
    Route::post('/outgoing', [OutgoingLetterController::class, 'store']);
    Route::get('/outgoing/{correspondence}', [OutgoingLetterController::class, 'show']);
    Route::put('/outgoing/{correspondence}', [OutgoingLetterController::class, 'update']);
    Route::delete('/outgoing/{correspondence}', [OutgoingLetterController::class, 'destroy']);
    Route::post('/outgoing/{correspondence}/submit', [OutgoingLetterController::class, 'submitApproval']);
    Route::post('/outgoing/{correspondence}/upload-file', [OutgoingLetterController::class, 'uploadFile']);
    Route::post('/outgoing/{correspondence}/approve', [OutgoingLetterController::class, 'approve']);
    Route::post('/outgoing/{correspondence}/reject', [OutgoingLetterController::class, 'reject']);
    Route::post('/outgoing/{correspondence}/send-external', [OutgoingLetterController::class, 'sendExternal'])
        ->middleware('role:super_admin,tu,sekretaris,pimpinan');
    Route::get('/outgoing/{correspondence}/signed-url', [OutgoingLetterController::class, 'signedUrl']);

    // Digital Archive & Retention
    Route::get('/archive', [ArchiveController::class, 'index']);
    Route::get('/archive/{correspondence}', [ArchiveController::class, 'show']);
    Route::post('/correspondences/{correspondence}/archive', [ArchiveController::class, 'archive'])
        ->middleware('role:super_admin,tu,pimpinan');
    Route::post('/correspondences/{correspondence}/unarchive', [ArchiveController::class, 'unarchive'])
        ->middleware('role:super_admin,tu,pimpinan');
    Route::put('/correspondences/{correspondence}/archive-meta', [ArchiveController::class, 'updateMeta'])
        ->middleware('role:super_admin,tu,pimpinan');
    Route::delete('/archive/{correspondence}', [ArchiveController::class, 'destroy'])
        ->middleware('role:super_admin');

    // Executive Analytics & Reports Export
    Route::get('/agenda-numbers/status', [MasterConfigController::class, 'agendaStatus']);
    Route::post('/agenda-numbers/counter', [MasterConfigController::class, 'updateAgendaCounter'])
        ->middleware('role:super_admin,tu');

    Route::middleware('role:super_admin,tu,sekretaris,pimpinan')->group(function () {
        Route::get('/analytics/dashboard', [AnalyticsReportController::class, 'dashboard']);
        Route::get('/analytics/traffic', [AnalyticsReportController::class, 'traffic']);
        Route::get('/reports/agenda/export', [AnalyticsReportController::class, 'export']);
    });

    // Super Admin & Leadership read-only audit logs
    Route::get('/audit-logs', [MasterConfigController::class, 'auditLogs'])
        ->middleware('role:super_admin,pimpinan');

    // Super Admin only configuration & user/unit management
    Route::middleware('role:super_admin')->group(function () {
        Route::post('/units', [UnitController::class, 'store']);
        Route::put('/units/{unit}', [UnitController::class, 'update']);
        Route::delete('/units/{unit}', [UnitController::class, 'destroy']);

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);

        Route::post('/classifications', [MasterConfigController::class, 'storeClassification']);
        Route::put('/classifications/{classificationCode}', [MasterConfigController::class, 'updateClassification']);
        Route::delete('/classifications/{classificationCode}', [MasterConfigController::class, 'destroyClassification']);

        Route::post('/contact-categories', [ContactController::class, 'storeCategory']);
        Route::put('/contact-categories/{value}', [ContactController::class, 'updateCategory']);
        Route::delete('/contact-categories/{value}', [ContactController::class, 'destroyCategory']);

        Route::get('/settings', [MasterConfigController::class, 'settings']);
        Route::put('/settings', [MasterConfigController::class, 'updateSettings']);
        Route::post('/settings/branding', [BrandingController::class, 'update']);
        Route::delete('/settings/branding/logo', [BrandingController::class, 'destroyLogo']);

        Route::get('/integrations/wa/groups', [IntegrationController::class, 'waGroups']);
        Route::get('/integrations/wa/status', [IntegrationController::class, 'waStatus']);
        Route::get('/integrations/wa/qr', [IntegrationController::class, 'waQr']);
        Route::post('/integrations/wa/session', [IntegrationController::class, 'createWaSession']);
        Route::post('/integrations/wa/test', [IntegrationController::class, 'waTestSend']);
        Route::get('/notifications/logs', [IntegrationController::class, 'notificationLogs']);
        Route::post('/notifications/logs/{notificationLog}/retry', [IntegrationController::class, 'retryNotification']);

        Route::get('/license/status', [LicenseController::class, 'status']);
        Route::post('/license/activate', [LicenseController::class, 'activate']);
        Route::post('/license/sync', [LicenseController::class, 'sync']);
        Route::post('/license/deactivate', [LicenseController::class, 'deactivate']);
    });
});
