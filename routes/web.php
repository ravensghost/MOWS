<?php

declare(strict_types=1);

use App\Http\Controllers\CandidatePetitionSubmissionController;
use App\Http\Controllers\ClientDiagnosticsController;
use App\Http\Controllers\ContentReportSubmissionController;
use App\Http\Controllers\CorrespondenceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FolioAuthoringController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\PasskeyController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SecureMediaController;
use App\Http\Middleware\CheckBannedIpOrEmail;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authenticated Member Routes
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function (): void {
    // Dashboard & Leave of Absence (LOA) Management
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/dashboard/loa', [DashboardController::class, 'updateLoa'])->name('dashboard.loa');

    // Profile & User Configurations Management
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::patch('/profile/configurations', [ProfileController::class, 'updateConfigurations'])->name('profile.configurations.update');
    Route::post('/profile/export', [ProfileController::class, 'exportData'])
        ->middleware('throttle:5,1')
        ->name('profile.export');

    // WebAuthn Passkeys Management (Pure-PHP lbuchs/webauthn)
    Route::post('/profile/passkeys/register/options', [PasskeyController::class, 'registerOptions'])
        ->middleware('throttle:15,1')
        ->name('passkeys.register.options');
    Route::post('/profile/passkeys/register/verify', [PasskeyController::class, 'registerVerify'])
        ->middleware('throttle:15,1')
        ->name('passkeys.register.verify');
    Route::delete('/profile/passkeys/{passkey}', [PasskeyController::class, 'destroy'])
        ->whereNumber('passkey')
        ->name('passkeys.destroy');

    // TOTP Multi-Factor Authentication Management (RFC 6238)
    Route::post('/profile/mfa/totp/setup', [MfaController::class, 'setup'])
        ->middleware('throttle:15,1')
        ->name('mfa.totp.setup');
    Route::post('/profile/mfa/totp/confirm', [MfaController::class, 'confirm'])
        ->middleware('throttle:10,1')
        ->name('mfa.totp.confirm');
    Route::post('/profile/mfa/totp/backup-codes', [MfaController::class, 'regenerateBackupCodes'])
        ->middleware('throttle:10,1')
        ->name('mfa.totp.backup_codes');
    Route::delete('/profile/mfa/totp', [MfaController::class, 'destroy'])
        ->middleware('throttle:10,1')
        ->name('mfa.totp.destroy');

    // Story Engine: Folio Authoring & Co-Writing Locks
    Route::get('/folios/create', [FolioAuthoringController::class, 'createFolio'])->name('folios.create');
    Route::get('/folios/{folio}/edit', [FolioAuthoringController::class, 'editFolio'])->name('folios.edit');
    Route::post('/folios', [FolioAuthoringController::class, 'storeFolio'])->name('folios.store');
    Route::post('/folios/autosave', [FolioAuthoringController::class, 'autoSave'])->name('folios.autosave.new');
    Route::post('/folios/{folio}/autosave', [FolioAuthoringController::class, 'autoSave'])->name('folios.autosave');
    Route::post('/folios/{folio}/lock', [FolioAuthoringController::class, 'acquireLock'])->name('folios.lock');
    Route::post('/folios/{folio}/ping', [FolioAuthoringController::class, 'pingLockWriter'])->name('folios.ping');
    Route::post('/folios/{folio}/unlock', [FolioAuthoringController::class, 'releaseLock'])->name('folios.unlock');
    Route::post('/folios/{folio}/force-unlock', [FolioAuthoringController::class, 'forceUnlock'])->name('folios.force_unlock');

    // Correspondence Engine (Private Messaging)
    Route::get('/correspondence/{threadId?}', [CorrespondenceController::class, 'index'])->name('correspondence.index');
    Route::post('/correspondence/new', [CorrespondenceController::class, 'store'])->name('correspondence.store');
    Route::post('/correspondence/{thread}/reply', [CorrespondenceController::class, 'reply'])->name('correspondence.reply');

    // Persona Portrait & Gallery Management
    Route::post('/bio/{persona}/portrait', [PortalController::class, 'uploadPersonaPortrait'])->name('bio.portrait.upload');
    Route::post('/bio/{persona}/portrait/primary', [PortalController::class, 'setPrimaryPersonaPortrait'])->name('bio.portrait.primary');
    Route::delete('/bio/{persona}/portrait', [PortalController::class, 'deletePersonaPortrait'])->name('bio.portrait.delete');

    // Explicit Candidate Petition Submission (inside auth group)
    Route::post('/form/submit/{identifier}', [CandidatePetitionSubmissionController::class, 'submit'])
        ->middleware([CheckBannedIpOrEmail::class, 'throttle:public-submissions', 'antibot'])
        ->name('petition.submit.id');
});

/*
|--------------------------------------------------------------------------
| Core Framework & Modular Includes
|--------------------------------------------------------------------------
*/
require __DIR__.'/setup.php';
require __DIR__.'/auth.php';
require __DIR__.'/admin.php';

/*
|--------------------------------------------------------------------------
| Public Portal & Catch-All Routes
|--------------------------------------------------------------------------
*/

// Dynamic Candidate Petition Forms (public section)
Route::post('/form/{type}', [CandidatePetitionSubmissionController::class, 'submit'])
    ->middleware([CheckBannedIpOrEmail::class, 'throttle:public-submissions', 'antibot'])
    ->name('petition.submit');

// Player-Facing Content & Safety Reporting (Rate-Limited + Anti-Bot)
Route::post('/reports', [ContentReportSubmissionController::class, 'store'])
    ->middleware(['throttle:public-submissions', 'antibot'])
    ->name('reports.store');

// Public Persona Biographies
Route::get('/bio/{persona}', [PortalController::class, 'showBio'])->name('bio.show');

Route::post('/diagnostics/client-error', [ClientDiagnosticsController::class, 'store'])
    ->middleware('throttle:public-submissions')
    ->name('diagnostics.client_error');

// Permission-Gated Dual-Zone Private Media Delivery (Module 8)
Route::get('/media/secure/{path}', [SecureMediaController::class, 'show'])
    ->where('path', '.*')
    ->name('media.secure');

// The Book Builder Catch-All (Must remain absolute last; explicitly excludes /setup)
Route::get('/{bookUrl?}', [PortalController::class, 'showBook'])
    ->where('bookUrl', '^(?!setup(?:/|$)).*')
    ->name('book.show');
