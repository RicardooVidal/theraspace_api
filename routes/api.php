<?php

use App\Http\Controllers\Admin\CompanyController as AdminCompanyController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\MedicalRecordController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TelescopeAccessController;
use App\Http\Controllers\WaitListController;
use App\Http\Middleware\CheckSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/telescope-access', [TelescopeAccessController::class, 'store'])
    ->middleware('throttle:10,1');

Route::get('/user', function (Request $request) {
    return response()->json(['data' => $request->user()]);
})->middleware('auth:sanctum');

Route::get(
    '/auth/google/callback',
    [GoogleCalendarController::class, 'callback']
);

Route::middleware('auth:sanctum')->get(
    '/google/connect',
    [GoogleCalendarController::class, 'connect']
);

Route::middleware('auth:sanctum')->get(
    '/google/testing',
    [GoogleCalendarController::class, 'test']
);

Route::post('/login', [AuthController::class, 'login'])->name('login');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')
    ->middleware('auth:sanctum');
Route::post('/register', [AuthController::class, 'register'])->name('register');
Route::get('/companies', [AuthController::class, 'companies'])
    ->whereUuid('user')
    ->name('companies')
    ->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'root'])->prefix('admin')->group(function () {
    Route::get('/companies', [AdminCompanyController::class, 'index'])->name('admin.companies.index');
    Route::post('/companies', [AdminCompanyController::class, 'store'])->name('admin.companies.store');
    Route::get('/companies/{company:uuid}', [AdminCompanyController::class, 'show'])
        ->whereUuid('company')
        ->name('admin.companies.show');
    Route::put('/companies/{company:uuid}', [AdminCompanyController::class, 'update'])
        ->whereUuid('company')
        ->name('admin.companies.update');
});

Route::get('/reports/download/{tenant}/{report}', [ReportController::class, 'download'])
    ->where('tenant', '[a-z][a-z0-9_]{0,62}')
    ->whereUuid('report')
    ->middleware('signed')
    ->name('reports.download');

Route::middleware([CheckSchema::class, 'auth:sanctum'])->group(function () {
    Route::resource('patient', PatientController::class)->except(['update']);
    Route::group(['prefix' => 'patient', 'as' => 'patient.'], function () {
        Route::get('/select/get', [PatientController::class, 'select'])->name('select');
        Route::get('/options-appointments/get/{patient:uuid}', [PatientController::class, 'getOptionsForAppointment'])
            ->whereUuid('uuid')
            ->name('options-appointments');
        Route::put('/', [PatientController::class, 'update'])->name('update');
    });

    Route::resource('wait-list', WaitListController::class)
        ->only(['index', 'store', 'destroy']);
    Route::resource('contract', ContractController::class)->except(['update']);
    //        Route::put('contract', [ContractController::class, 'update'])->name('contract.update');

    Route::resource('appointment', AppointmentController::class)->except(['update']);
    Route::put('appointment', [AppointmentController::class, 'update'])->name('appointment.update');
    Route::patch('appointment/{uuid}/attendance', [AppointmentController::class, 'updateAttendance'])
        ->whereUuid('uuid')->name('appointment.attendance');

    Route::get('/medical-record/get-by-patient/{uuid}', [MedicalRecordController::class, 'getMedicalRecord'])
        ->whereUuid('uuid')
        ->name('medical-record.get-by-patient');

    Route::post('/medical-record/import', [MedicalRecordController::class, 'importMedicalRecord'])
        ->name('medical-record.import');

    Route::get('/finance/summary', [FinanceController::class, 'summary'])
        ->name('finance.summary');

    Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
    Route::get('/reports/{report}', [ReportController::class, 'show'])
        ->whereUuid('report')
        ->name('reports.show');
    Route::post('/reports/{report}/cancel', [ReportController::class, 'cancel'])
        ->whereUuid('report')
        ->name('reports.cancel');

    Route::get('/dashboard/summary', [DashboardController::class, 'summary'])
        ->name('dashboard.summary');
});
