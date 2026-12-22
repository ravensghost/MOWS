<?php

declare(strict_types=1);

use App\Http\Controllers\CandidatePetitionSubmissionController;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Controllers\ContentReportSubmissionController;
use App\Http\Controllers\CorrespondenceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FolioAuthoringController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Middleware\CheckBannedIpOrEmail;
use App\Http\Middleware\EnsureInstalled;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Log;

/*
|--------------------------------------------------------------------------
| Authenticated Member Routes
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function (): void {
    // Dashboard & Leave of Absence (LOA) Management
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/dashboard/loa', [DashboardController::class, 'updateLoa'])->name('dashboard.loa');

    // Profile Management
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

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
require __DIR__ . '/setup.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/admin.php';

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

Route::post('/diagnostics/client-error', function (\Illuminate\Http\Request $request, \App\Services\ErrorDiagnosticsService $diagnostics) {
    $enabledRaw = \App\Models\Configuration::where('configuration_token', 'client_error_reporting_enabled')
        ->value('configuration_payload');

    if (! in_array(strtolower(trim((string) $enabledRaw)), ['1', 'true', 'yes', 'enabled', 'on'], true)) {
        return response()->json([
            'status' => 'success',
            'message' => 'Client error reporting is disabled.',
            'data' => null,
            'redirect' => null,
        ], 200);
    }

    $validated = $request->validate([
        'message' => 'required|string|max:500',
        'source' => 'nullable|string|max:255',
        'line' => 'nullable|integer|min:0',
        'column' => 'nullable|integer|min:0',
    ]);

    $errorId = $diagnostics->generateErrorId();

    Log::warning("[{$errorId}] Client JS Error: " . $diagnostics->redactSecrets($validated['message']), [
        'error_id' => $errorId,
        'source' => $validated['source'] ?? null,
        'line' => $validated['line'] ?? 0,
        'column' => $validated['column'] ?? 0,
        'ip' => $request->ip(),
    ]);

    return response()->json([
        'status' => 'success',
        'message' => 'Client error logged.',
        'data' => ['error_id' => $errorId],
        'redirect' => null,
    ], 200);
})->middleware('throttle:public-submissions')->name('diagnostics.client_error');

// The Book Builder Catch-All (Must remain absolute last; explicitly excludes /setup)
Route::get('/{bookUrl?}', [PortalController::class, 'showBook'])
    ->where('bookUrl', '^(?!setup(?:/|$)).*')
    ->name('book.show');