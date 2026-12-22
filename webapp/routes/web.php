<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\HospitalController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\RecordController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('login/code', [AuthController::class, 'challenge'])->name('login.code');
    Route::post('login/code', [AuthController::class, 'verify'])->middleware('throttle:code');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('account', [AccountController::class, 'show'])->name('account');
    Route::put('account/password', [AccountController::class, 'password'])->middleware('throttle:code')->name('account.password');
    Route::post('account/two-factor', [AccountController::class, 'confirm'])->middleware('throttle:code')->name('account.2fa');
    Route::delete('account/two-factor', [AccountController::class, 'disable'])->middleware('throttle:code');
});

Route::middleware(['auth', 'ready'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('patients', [PatientController::class, 'index'])->name('patients.index');
    Route::get('export', [ExportController::class, 'show'])->name('export');
    Route::post('export', [ExportController::class, 'download'])->middleware('throttle:export');

    Route::middleware('can:edit-patients')->group(function () {
        Route::get('patients/new', [PatientController::class, 'create'])->name('patients.create');
        Route::post('patients', [PatientController::class, 'store'])->name('patients.store');
        Route::get('patients/{patient}/edit', [PatientController::class, 'edit'])->name('patients.edit');
        Route::put('patients/{patient}', [PatientController::class, 'update'])->name('patients.update');

        Route::post('patients/{patient}/files', [AttachmentController::class, 'store'])->name('files.store');
        Route::get('patients/{patient}/files/{file}', [AttachmentController::class, 'show'])->whereNumber('file')->name('files.show');
        Route::delete('patients/{patient}/files/{file}', [AttachmentController::class, 'destroy'])->whereNumber('file');

        Route::pattern('type', implode('|', array_keys(RecordController::TYPES)));
        Route::get('patients/{patient}/{type}/new', [RecordController::class, 'create'])->name('records.create');
        Route::post('patients/{patient}/{type}', [RecordController::class, 'store'])->name('records.store');
        Route::get('patients/{patient}/{type}/{id}', [RecordController::class, 'edit'])->whereNumber('id')->name('records.edit');
        Route::put('patients/{patient}/{type}/{id}', [RecordController::class, 'update'])->whereNumber('id');
        Route::delete('patients/{patient}/{type}/{id}', [RecordController::class, 'destroy'])->whereNumber('id');

        Route::get('import', [ImportController::class, 'show'])->name('import');
        Route::post('import', [ImportController::class, 'upload'])->name('import.upload');
        Route::get('import/template', [ImportController::class, 'template'])->name('import.template');
        Route::post('import/confirm', [ImportController::class, 'confirm'])->name('import.confirm');
    });

    Route::get('patients/{patient}', [PatientController::class, 'show'])->name('patients.show');

    Route::middleware('can:admin')->group(function () {
        Route::delete('patients/{patient}', [PatientController::class, 'destroy'])->name('patients.destroy');
        Route::post('patients/{code}/restore', [PatientController::class, 'restore'])->name('patients.restore');

        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::resource('hospitals', HospitalController::class)->only(['index', 'store', 'edit', 'update']);
        Route::post('hospitals/{hospital}/doctors', [HospitalController::class, 'storeDoctor'])->name('doctors.store');
        Route::delete('doctors/{doctor}', [HospitalController::class, 'destroyDoctor'])->name('doctors.destroy');
        Route::get('audit', AuditController::class)->name('audit');
    });
});
