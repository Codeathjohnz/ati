<?php

use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\RpRankingController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\SettingController;
use App\Http\Controllers\Api\Admin\StorageMonitorController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\CompetencyGapController;
use App\Http\Controllers\Api\CompetencyStandardController;
use App\Http\Controllers\Api\DocumentSubmissionController;
use App\Http\Controllers\Api\HelpController;
use App\Http\Controllers\Api\JoinController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RequiredDocumentController;
use App\Http\Controllers\Api\RpEvaluationController;
use App\Http\Controllers\Api\TraineeProfileController;
use App\Http\Controllers\Api\TraineeSelfController;
use App\Http\Controllers\Api\TraineeTestController;
use App\Http\Controllers\Api\TrainingConfirmationController;
use App\Http\Controllers\Api\TrainingEvaluationController;
use App\Http\Controllers\Api\TrainingHistoryController;
use App\Http\Controllers\Api\TrainingProgramController;
use App\Http\Controllers\Api\TrainingProgramPosterController;
use App\Http\Controllers\Api\TrainingProgramTestController;
use App\Http\Controllers\Api\TrainingRegistrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::post('auth/google', [AuthController::class, 'google'])->middleware('throttle:auth');
    Route::post('auth/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:auth');
    Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:auth');

    // Public — what scanning a certificate's QR code (or visiting its
    // verification link directly) lands on. No auth, by design: anyone
    // holding a certificate should be able to prove it's genuine.
    Route::get('verify/{certificateNumber}', [CertificateController::class, 'verify']);

    // Public — the landing page a scanned Registration QR opens, and the
    // self sign-up it leads to. Throttled since it creates accounts.
    Route::get('join', [JoinController::class, 'show']);
    Route::get('join/locations', [MetaController::class, 'locations']);
    Route::get('join/barangays', [JoinController::class, 'barangays']);
    Route::post('join/register', [JoinController::class, 'register'])->middleware('throttle:10,1');

    // Public — the competency standards behind the Competency Gap Analysis (info page).
    Route::get('competency-standards', [CompetencyStandardController::class, 'index']);

    // Public — a training's promotional poster (shown on the sign-up page and trainee cards).
    Route::get('training-programs/{trainingProgram}/poster', [TrainingProgramPosterController::class, 'show']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);

        Route::get('help/manual', [HelpController::class, 'manual']);
        Route::get('help/manual/pdf', [HelpController::class, 'manualPdf']);

        Route::get('meta', [MetaController::class, 'index']);
        Route::get('meta/locations', [MetaController::class, 'locations']);
        Route::get('evaluation-forms', [TrainingEvaluationController::class, 'forms']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('notifications/{id}/read', [NotificationController::class, 'markRead']);

        // Administrator Module
        Route::middleware('role:admin')->prefix('admin')->group(function () {
            Route::apiResource('users', UserController::class)->except(['destroy']);
            Route::delete('users/{user}', [UserController::class, 'destroy']);
            Route::post('users/{user}/activate', [UserController::class, 'activate']);
            Route::post('users/{user}/deactivate', [UserController::class, 'deactivate']);
            Route::get('settings', [SettingController::class, 'index']);
            Route::put('settings', [SettingController::class, 'update']);
            Route::get('audit-logs', [AuditLogController::class, 'index']);
            Route::get('storage', [StorageMonitorController::class, 'index']);
            Route::get('resource-person-names', [\App\Http\Controllers\Api\ResourcePersonPortalController::class, 'names']);
            Route::get('rp-rankings', [RpRankingController::class, 'index']);
            Route::get('rp-rankings/{key}', [RpRankingController::class, 'show']);
            // RP evaluation reports in ATI's own export layout (Excel / print).
            Route::get('rp-evaluation-reports/{type}/download', [\App\Http\Controllers\Api\Admin\RpEvaluationReportController::class, 'download'])->whereIn('type', ['full', 'topic']);
            Route::get('rp-evaluation-reports/{type}/print', [\App\Http\Controllers\Api\Admin\RpEvaluationReportController::class, 'print'])->whereIn('type', ['full', 'topic']);
            Route::apiResource('required-documents', RequiredDocumentController::class)
                ->except(['show'])
                ->parameters(['required-documents' => 'requiredDocument']);
        });

        // Project Officer Module (admins may also perform these actions)
        Route::middleware('role:admin,project_officer')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'index']);
            Route::get('trainees', [TraineeProfileController::class, 'index']);
            Route::post('trainees', [TraineeProfileController::class, 'store']);
            Route::get('trainees/{trainee}', [TraineeProfileController::class, 'show']);
            Route::put('trainees/{trainee}', [TraineeProfileController::class, 'update']);
            Route::delete('trainees/{trainee}', [TraineeProfileController::class, 'destroy']);
            Route::post('trainees/{trainee}/link-account', [TraineeProfileController::class, 'linkAccount']);
            Route::get('trainees/{trainee}/activity-history', [TraineeProfileController::class, 'activityHistory']);
            Route::get('trainees/{trainee}/activity-history/print', [ReportController::class, 'traineeActivityHistoryPdf']);

            Route::get('trainees/{trainee}/training-history', [TrainingHistoryController::class, 'index']);
            // No manual "record attendance": attendance comes only from the training's attendance QR code (me/attend).
            Route::put('training-history/{trainingHistory}', [TrainingHistoryController::class, 'update']);
            Route::delete('training-history/{trainingHistory}', [TrainingHistoryController::class, 'destroy']);

            Route::get('trainees/{trainee}/documents', [DocumentSubmissionController::class, 'forTrainee']);
            Route::get('training-history/{trainingHistory}/documents', [DocumentSubmissionController::class, 'forTrainingHistory']);
            Route::put('training-history/{trainingHistory}/documents/{requiredDocumentId}', [DocumentSubmissionController::class, 'update']);
            Route::get('training-history/{trainingHistory}/documents/{requiredDocumentId}/download', [DocumentSubmissionController::class, 'download']);

            Route::get('training-programs/{trainingProgram}/tests/{type}', [TrainingProgramTestController::class, 'show']);
            Route::put('training-programs/{trainingProgram}/tests/{type}', [TrainingProgramTestController::class, 'upsert']);
            Route::delete('training-programs/{trainingProgram}/tests/{type}', [TrainingProgramTestController::class, 'destroy']);
            Route::post('training-programs/{trainingProgram}/tests/{type}/publish', [TrainingProgramTestController::class, 'publish']);
            Route::post('training-programs/{trainingProgram}/tests/{type}/unpublish', [TrainingProgramTestController::class, 'unpublish']);
            Route::post('training-programs/{trainingProgram}/tests/{type}/review', [TrainingProgramTestController::class, 'setReview']);
            Route::get('training-programs/{trainingProgram}/evaluations', [TrainingEvaluationController::class, 'summary']);

            Route::get('trainees/{trainee}/competency-gaps', [CompetencyGapController::class, 'forTrainee']);
            Route::get('competency-gaps', [CompetencyGapController::class, 'index']);
            Route::post('competency-standards/commodities', [CompetencyStandardController::class, 'storeCommodity']);
            Route::put('competency-standards/commodities/{commodity}', [CompetencyStandardController::class, 'updateCommodity']);
            Route::delete('competency-standards/commodities/{commodity}', [CompetencyStandardController::class, 'destroyCommodity']);
            Route::post('competency-standards/courses', [CompetencyStandardController::class, 'storeCourse']);
            Route::put('competency-standards/courses/{course}', [CompetencyStandardController::class, 'updateCourse']);
            Route::delete('competency-standards/courses/{course}', [CompetencyStandardController::class, 'destroyCourse']);

            Route::get('trainees/{trainee}/training-programs/{trainingProgram}/certificate', [CertificateController::class, 'forTrainee']);
            Route::get('trainees/{trainee}/training-programs/{trainingProgram}/certificate/download', [CertificateController::class, 'download']);

            Route::apiResource('training-programs', TrainingProgramController::class)
                ->parameters(['training-programs' => 'trainingProgram']);
            Route::get('resource-person-accounts', [\App\Http\Controllers\Api\ResourcePersonPortalController::class, 'accounts']);
            Route::get('training-programs-upcoming', [TrainingProgramController::class, 'upcoming']);
            Route::get('training-programs/{trainingProgram}/confirmations', [TrainingConfirmationController::class, 'forTrainingProgram']);
            Route::get('trainees/{trainee}/confirmations', [TrainingConfirmationController::class, 'forTrainee']);
            Route::post('confirmations/{confirmation}/respond', [TrainingConfirmationController::class, 'respond']);

            Route::get('compliance-tracker', [\App\Http\Controllers\Api\ComplianceTrackerController::class, 'index']);
            // Per-training monitoring: participants' attendance, tests, evaluations, documents and status.
            Route::get('training-programs/{trainingProgram}/monitoring', [\App\Http\Controllers\Api\ProgramMonitoringController::class, 'show']);
            Route::post('training-programs/{trainingProgram}/participants', [\App\Http\Controllers\Api\ProgramMonitoringController::class, 'addParticipant']);
            Route::patch('training-programs/{trainingProgram}/participants/{registration}', [\App\Http\Controllers\Api\ProgramMonitoringController::class, 'updateParticipant']);
            Route::delete('training-programs/{trainingProgram}/participants/{registration}', [\App\Http\Controllers\Api\ProgramMonitoringController::class, 'removeParticipant']);
            Route::put('training-programs/{trainingProgram}/attendance', [\App\Http\Controllers\Api\ProgramMonitoringController::class, 'recordAttendance']);
            Route::delete('training-programs/{trainingProgram}/attendance/{attendanceLog}', [\App\Http\Controllers\Api\ProgramMonitoringController::class, 'removeAttendance']);
            Route::post('training-programs/{trainingProgram}/sessions/close', [\App\Http\Controllers\Api\ProgramMonitoringController::class, 'closeSession']);
            Route::get('training-programs/{trainingProgram}/registrations', [TrainingRegistrationController::class, 'forTrainingProgram']);
            Route::get('training-programs/{trainingProgram}/attendance-qr', [AttendanceController::class, 'generateQr']);
            Route::get('training-programs/{trainingProgram}/registration-qr', [JoinController::class, 'generateQr']);
            Route::post('training-programs/{trainingProgram}/poster', [TrainingProgramPosterController::class, 'store']);
            Route::delete('training-programs/{trainingProgram}/poster', [TrainingProgramPosterController::class, 'destroy']);

            Route::get('reports/attendance', [ReportController::class, 'attendance']);
            Route::get('reports/attendance/pdf', [ReportController::class, 'attendancePdf']);
            Route::get('reports/document-compliance', [ReportController::class, 'documentCompliance']);
            Route::get('reports/document-compliance/pdf', [ReportController::class, 'documentCompliancePdf']);
            Route::get('reports/competency-gaps', [ReportController::class, 'competencyGaps']);
            Route::get('reports/competency-gaps/pdf', [ReportController::class, 'competencyGapsPdf']);
            Route::get('reports/demographics', [ReportController::class, 'demographics']);
            Route::get('reports/demographics/pdf', [ReportController::class, 'demographicsPdf']);
            Route::get('reports/{report}/preview', [ReportController::class, 'preview'])
                ->whereIn('report', ['attendance', 'document-compliance', 'competency-gaps', 'demographics']);
        });

        // Trainee Module: self-service only, scoped server-side to the caller's own profile
        // Resource Person accounts: their trainings, participants and ratings.
        Route::middleware('role:resource_person')->prefix('resource-person')->group(function () {
            Route::get('me', [\App\Http\Controllers\Api\ResourcePersonPortalController::class, 'me']);
            Route::get('trainings/{trainingProgram}', [\App\Http\Controllers\Api\ResourcePersonPortalController::class, 'training']);
        });

        Route::middleware('role:trainee')->prefix('trainee')->group(function () {
            Route::get('me', [TraineeSelfController::class, 'profile']);
            Route::get('me/documents', [TraineeSelfController::class, 'documentCompliance']);
            Route::get('me/competency-gaps', [TraineeSelfController::class, 'competencyGaps']);
            Route::get('me/confirmations', [TraineeSelfController::class, 'confirmations']);
            Route::post('me/confirmations/{confirmation}/respond', [TrainingConfirmationController::class, 'respond']);

            Route::get('me/training-programs-posted', [TrainingRegistrationController::class, 'posted']);
            Route::get('me/upcoming-trainings', [TrainingRegistrationController::class, 'upcoming']);
            Route::post('me/training-programs/{trainingProgram}/register', [TrainingRegistrationController::class, 'register']);
            Route::delete('me/training-programs/{trainingProgram}/register', [TrainingRegistrationController::class, 'withdraw']);
            Route::post('me/attend', [AttendanceController::class, 'scan']);
            Route::post('me/join', [JoinController::class, 'joinExisting']);
            Route::get('me/activity-history', [TraineeSelfController::class, 'activityHistory']);

            Route::post('me/training-history/{trainingHistory}/documents/{requiredDocumentId}/upload', [DocumentSubmissionController::class, 'uploadAsTrainee']);
            Route::get('me/training-history/{trainingHistory}/documents/{requiredDocumentId}/download', [DocumentSubmissionController::class, 'download']);

            Route::get('me/training-history/{trainingHistory}/tests/{type}', [TraineeTestController::class, 'show']);
            Route::post('me/training-history/{trainingHistory}/tests/{type}/attempt', [TraineeTestController::class, 'attempt']);

            Route::get('me/training-history/{trainingHistory}/evaluation', [RpEvaluationController::class, 'show']);
            Route::post('me/training-history/{trainingHistory}/evaluation', [RpEvaluationController::class, 'store']);

            Route::get('me/training-history/{trainingHistory}/record', [\App\Http\Controllers\Api\TraineeRecordController::class, 'show']);
            Route::get('me/training-history/{trainingHistory}/re-entry-plan', [\App\Http\Controllers\Api\TraineeRecordController::class, 'reEntryPlan']);
            Route::post('me/training-history/{trainingHistory}/re-entry-plan', [\App\Http\Controllers\Api\TraineeRecordController::class, 'submitReEntryPlan']);
            Route::get('me/training-history/{trainingHistory}/forms', [TrainingEvaluationController::class, 'mine']);
            Route::get('me/training-history/{trainingHistory}/forms/{form}', [TrainingEvaluationController::class, 'show']);
            Route::post('me/training-history/{trainingHistory}/forms/{form}', [TrainingEvaluationController::class, 'store']);

            Route::get('me/training-programs/{trainingProgram}/certificate', [CertificateController::class, 'mine']);
            Route::get('me/training-programs/{trainingProgram}/certificate/download', [CertificateController::class, 'downloadMine']);
        });
    });
});
