<?php

use App\Http\Controllers\Api\V1\AcademicYearController;
use App\Http\Controllers\Api\V1\FeeScheduleController;
use App\Http\Controllers\Api\V1\FeeTypeController;
use App\Http\Controllers\Api\V1\InstallmentPlanController;
use App\Http\Controllers\Api\V1\SchoolClassController;
use App\Http\Middleware\RequireReferenceRole;
use App\Models\AcademicYear;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\SchoolClass;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:sanctum', RequireReferenceRole::class])->group(function (): void {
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
