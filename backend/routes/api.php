<?php

use App\Http\Controllers\Api\V1\AcademicYearController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CashPaymentController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\FeeScheduleController;
use App\Http\Controllers\Api\V1\FeeTypeController;
use App\Http\Controllers\Api\V1\GuardianActivationController;
use App\Http\Controllers\Api\V1\GuardianController;
use App\Http\Controllers\Api\V1\InstallmentPlanController;
use App\Http\Controllers\Api\V1\MomoPaymentController;
use App\Http\Controllers\Api\V1\MyNotificationController;
use App\Http\Controllers\Api\V1\NotificationLogController;
use App\Http\Controllers\Api\V1\OpenFeesController;
use App\Http\Controllers\Api\V1\OverdueStatsController;
use App\Http\Controllers\Api\V1\PaymentListController;
use App\Http\Controllers\Api\V1\PaymentReceiptController;
use App\Http\Controllers\Api\V1\RefundController;
use App\Http\Controllers\Api\V1\ReminderController;
use App\Http\Controllers\Api\V1\SchoolClassController;
use App\Http\Controllers\Api\V1\StatsController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\Api\V1\StudentGuardianController;
use App\Http\Controllers\Webhooks\MomoWebhookController;
use App\Http\Middleware\RequireReferenceRole;
use App\Http\Middleware\RequireStatsRole;
use App\Http\Middleware\RequireStudentGuardianRole;
use App\Models\AcademicYear;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\SchoolClass;
use App\Support\ReferenceRouteId;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes de l'API — préfixe /api/v1 (voir bootstrap/app.php)
|--------------------------------------------------------------------------
|
| Fichier UNIQUE pour toute l'équipe. Chaque US ajoute ses routes dans sa
| section ci-dessous, sans toucher aux sections des autres.
| Ne pas ajouter Route::prefix('v1') : le préfixe est déjà appliqué.
| Avant chaque PR : `php artisan route:list --path=api` pour vérifier
| qu'aucune route existante n'a disparu.
|
*/

// Socle : vérification que l'API répond (utilisé par la CI et le frontend).
Route::get('/ping', fn () => response()->json(['status' => 'ok']))->name('api.ping');

// --- US-03 Authentification (Elziana) ------------------------------------
// Route publique (l'utilisateur n'a pas encore de jeton) : 5 essais par minute, voir AppServiceProvider.
Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('api.auth.login');

Route::post('/auth/guardian-activation', [GuardianActivationController::class, 'activate'])->middleware('throttle:guardian-activation');

Route::middleware('auth:sanctum')->group(function () {
    // --- US-03 Authentification : routes protégées (Elziana) -------------
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
    Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');

    // --- US-04 Rôles et droits (Amos) ------------------------------------

    // TODO(US-12): Repointer cette route de test vers une vraie route /api/v1 protégée.
    Route::get('/role-access-check', fn () => response()->json(['status' => 'ok']))
        ->middleware('role:admin')
        ->name('api.role-access-check');

    // --- US-12 Référentiels (Stane) ---------------------------------------

    Route::middleware(RequireReferenceRole::class)
        ->where(array_fill_keys(['academicYear', 'schoolClass', 'feeType', 'feeSchedule', 'installmentPlan'], ReferenceRouteId::pattern()))
        ->group(function (): void {
            Route::get('academic-years', [AcademicYearController::class, 'index'])->can('viewAny', AcademicYear::class);
            Route::post('academic-years', [AcademicYearController::class, 'store'])->can('create', AcademicYear::class);
            Route::get('academic-years/{academicYear}', [AcademicYearController::class, 'show'])->can('view', 'academicYear');
            Route::put('academic-years/{academicYear}', [AcademicYearController::class, 'update'])->can('update', 'academicYear');
            Route::delete('academic-years/{academicYear}', [AcademicYearController::class, 'destroy'])->can('delete', 'academicYear');

            Route::get('classes', [SchoolClassController::class, 'index'])->can('viewAny', SchoolClass::class);
            Route::post('classes', [SchoolClassController::class, 'store'])->can('create', SchoolClass::class);
            Route::get('classes/{schoolClass}', [SchoolClassController::class, 'show'])->can('view', 'schoolClass');
            Route::put('classes/{schoolClass}', [SchoolClassController::class, 'update'])->can('update', 'schoolClass');
            Route::delete('classes/{schoolClass}', [SchoolClassController::class, 'destroy'])->can('delete', 'schoolClass');

            Route::get('fee-types', [FeeTypeController::class, 'index'])->can('viewAny', FeeType::class);
            Route::post('fee-types', [FeeTypeController::class, 'store'])->can('create', FeeType::class);
            Route::put('fee-types/{feeType}', [FeeTypeController::class, 'update'])->can('update', 'feeType');
            Route::delete('fee-types/{feeType}', [FeeTypeController::class, 'destroy'])->can('delete', 'feeType');

            Route::get('fee-schedules', [FeeScheduleController::class, 'index'])->can('viewAny', FeeSchedule::class);
            Route::post('fee-schedules', [FeeScheduleController::class, 'store'])->can('create', FeeSchedule::class);
            Route::put('fee-schedules/{feeSchedule}', [FeeScheduleController::class, 'update'])->can('update', 'feeSchedule');
            Route::delete('fee-schedules/{feeSchedule}', [FeeScheduleController::class, 'destroy'])->can('delete', 'feeSchedule');

            Route::get('installment-plans', [InstallmentPlanController::class, 'index'])->can('viewAny', InstallmentPlan::class);
            Route::post('installment-plans', [InstallmentPlanController::class, 'store'])->can('create', InstallmentPlan::class);
            Route::delete('installment-plans/{installmentPlan}', [InstallmentPlanController::class, 'destroy'])->can('delete', 'installmentPlan');
        });

    // --- US-13 Élèves et parents (Elziana) --------------------------------
    Route::middleware(RequireStudentGuardianRole::class)->group(function (): void {
        Route::get('/students', [StudentController::class, 'index']);
        Route::post('/students', [StudentController::class, 'store']);
        Route::get('/students/{student}', [StudentController::class, 'show'])->where('student', ReferenceRouteId::pattern());
        Route::put('/students/{student}', [StudentController::class, 'update'])->where('student', ReferenceRouteId::pattern());
        Route::delete('/students/{student}', [StudentController::class, 'destroy'])->where('student', ReferenceRouteId::pattern());
        Route::post('/students/{student}/guardians', StudentGuardianController::class)->where('student', ReferenceRouteId::pattern());

        Route::get('/guardians', [GuardianController::class, 'index']);
        Route::post('/guardians', [GuardianController::class, 'store']);
        Route::get('/guardians/{guardian}', [GuardianController::class, 'show'])->where('guardian', ReferenceRouteId::pattern());
        Route::put('/guardians/{guardian}', [GuardianController::class, 'update'])->where('guardian', ReferenceRouteId::pattern());
        Route::delete('/guardians/{guardian}', [GuardianController::class, 'destroy'])->where('guardian', ReferenceRouteId::pattern());
        Route::post('/guardians/{guardian}/activation', [GuardianActivationController::class, 'resend'])->where('guardian', ReferenceRouteId::pattern())->middleware('throttle:guardian-activation');

    });

    // --- US-14 / US-15 Inscriptions et relevés (Amos, Elziana) ------------
    Route::post('enrollments', [EnrollmentController::class, 'store']);
    Route::post('enrollments/{enrollment}/confirm', [EnrollmentController::class, 'confirm']);
    Route::get('enrollments', [EnrollmentController::class, 'index']);
    Route::get('enrollments/{enrollment}', [EnrollmentController::class, 'show']);
    Route::get('enrollments/{enrollment}/statement', [EnrollmentController::class, 'statement']);

    // --- US-17 Paiement MoMo (Uriel) ---------------------------------------
    Route::post('/payments/momo', [MomoPaymentController::class, 'store'])
        ->middleware('throttle:10,1');
    Route::get('/payments/{uuid}', [MomoPaymentController::class, 'show'])
        ->whereUuid('uuid')
        ->middleware('throttle:60,1');

    // --- US-25 / US-26 Espèces et remboursements (Amos, Elziana) ----------
    Route::post('/payments/cash', [CashPaymentController::class, 'store']);
    Route::get('/payments', PaymentListController::class);
    Route::get('/payments/{uuid}/receipt', PaymentReceiptController::class)->whereUuid('uuid');

    Route::get('/refunds', [RefundController::class, 'index'])
        ->middleware('role:admin|accountant|guardian')->name('api.refunds.index');
    Route::post('/refunds', [RefundController::class, 'store'])
        ->middleware('role:admin|accountant')->name('api.refunds.store');
    Route::post('/refunds/{refund}/approve', [RefundController::class, 'approve'])
        ->middleware('role:admin')->whereNumber('refund')->name('api.refunds.approve');
    Route::post('/refunds/{refund}/reject', [RefundController::class, 'reject'])
        ->middleware('role:admin')->whereNumber('refund')->name('api.refunds.reject');
    Route::post('/refunds/{refund}/process', [RefundController::class, 'process'])
        ->middleware('role:admin|accountant')->whereNumber('refund')->name('api.refunds.process');

    // --- US-29 / US-38 / US-39 Notifications (Gloria, Uriel) --------------
    Route::post('/notifications/reminders/run', [ReminderController::class, 'run'])
        ->middleware(['role:admin', 'throttle:5,1']);

    // --- US-42 Cloche de notifications (Fadine) ---------------------------
    Route::get('/notifications', [MyNotificationController::class, 'index'])
        ->middleware('role:admin|accountant|secretary|guardian')->name('api.notifications.index');
    Route::patch('/notifications/{id}/read', [MyNotificationController::class, 'read'])
        ->middleware('role:admin|accountant|secretary|guardian')->whereUuid('id')->name('api.notifications.read');

    Route::get('/notification-logs', [NotificationLogController::class, 'index'])
        ->middleware('role:admin|accountant')
        ->name('api.notification-logs.index');

    // --- US-34 / US-35 / US-36 Statistiques et exports (Stane, Amos, Elziana)
    Route::middleware(RequireStatsRole::class)->group(function (): void {
        Route::get('/stats/overview', [StatsController::class, 'overview'])->name('api.stats.overview');
        Route::get('/stats/collection-by-class', [StatsController::class, 'collectionByClass'])->name('api.stats.collection-by-class');
        Route::get('/stats/payments-timeline', [StatsController::class, 'timeline'])->name('api.stats.payments-timeline');
        Route::get('/stats/overdue', OverdueStatsController::class)->name('api.stats.overdue');
        Route::get('/stats/open-fees', OpenFeesController::class)->name('api.stats.open-fees');
    });

    // --- US-27 Journal d'audit (Laurel) ----------------------------------
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->middleware('role:admin')
        ->name('api.audit-logs.index');
});

// --- US-18 Webhook Mobile Money (Gloria) — hors auth, vérifié par signature

Route::post('/webhooks/momo', MomoWebhookController::class)->name('webhooks.momo');
