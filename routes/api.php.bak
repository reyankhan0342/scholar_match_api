<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\StudentProfileController;
use App\Http\Controllers\Api\V1\StudentEducationController;
use App\Http\Controllers\Api\V1\StudentEducationDocumentController;
use App\Http\Controllers\Api\V1\StudentResearchProfileController;
use App\Http\Controllers\Api\V1\StudentResearchProposalController;
use App\Http\Controllers\Api\V1\StudentResearchProposalDocumentController;
use App\Http\Controllers\Api\V1\StudentCvController;
use App\Http\Controllers\Api\V1\MyProfileController;
use App\Http\Controllers\Api\V1\AccountSettingsController;
use App\Http\Controllers\Api\V1\UniversityController;
use App\Http\Controllers\Api\V1\ProfessorMatchingController;
use App\Http\Controllers\Api\V1\OpenAiChatController;

/*
|--------------------------------------------------------------------------
| ScholarMatch MVP API
|--------------------------------------------------------------------------
| Auth, email OTP, profile, education, research proposals, CV,
| university directory, OpenAI chat and proposal-based professor matching.
| Professor matching results are not saved by these routes.
*/

// Legacy API health check.
Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'ScholarMatch API is running',
    ]);
});

// Legacy authentication endpoints (preserved for compatibility).
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1');

    Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])
        ->middleware('throttle:15,1');

    Route::post('/resend-otp', [AuthController::class, 'resendOtp'])
        ->middleware('throttle:3,1');
});

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'ScholarMatch API is running',
            'data' => ['status' => 'ok'],
        ]);
    });

    // Authentication and email OTP.
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])
            ->middleware('throttle:5,1');

        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:10,1');

        Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])
            ->middleware('throttle:15,1');

        Route::post('/resend-otp', [AuthController::class, 'resendOtp'])
            ->middleware('throttle:3,1');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    // Public university directory.
    Route::get('/universities', [UniversityController::class, 'index']);
    Route::get('/universities/{university}', [UniversityController::class, 'show'])
        ->whereNumber('university');

    // Authenticated student APIs.
    Route::middleware('auth:sanctum')->group(function () {
        // Complete student profile.
        Route::get('/my-profile', [MyProfileController::class, 'show']);

        // Personal information.
        Route::get('/profile', [StudentProfileController::class, 'show']);
        Route::put('/profile', [StudentProfileController::class, 'update']);

        // Academic education.
        Route::get('/educations', [StudentEducationController::class, 'index']);
        Route::post('/educations', [StudentEducationController::class, 'store']);
        Route::get('/educations/{id}', [StudentEducationController::class, 'show'])
            ->whereNumber('id');
        Route::put('/educations/{id}', [StudentEducationController::class, 'update'])
            ->whereNumber('id');
        Route::delete('/educations/{id}', [StudentEducationController::class, 'destroy'])
            ->whereNumber('id');

        // Education documents.
        Route::post(
            '/educations/{id}/documents/{type}',
            [StudentEducationDocumentController::class, 'upload']
        )->whereNumber('id')->whereIn('type', ['degree', 'transcript']);

        Route::get(
            '/educations/{id}/documents/{type}',
            [StudentEducationDocumentController::class, 'view']
        )->whereNumber('id')->whereIn('type', ['degree', 'transcript']);

        Route::get(
            '/educations/{id}/documents/{type}/download',
            [StudentEducationDocumentController::class, 'download']
        )->whereNumber('id')->whereIn('type', ['degree', 'transcript']);

        Route::delete(
            '/educations/{id}/documents/{type}',
            [StudentEducationDocumentController::class, 'destroy']
        )->whereNumber('id')->whereIn('type', ['degree', 'transcript']);

        // Research interests.
        Route::get('/research-profile', [StudentResearchProfileController::class, 'show']);
        Route::put('/research-profile', [StudentResearchProfileController::class, 'update']);

        // Research proposals.
        Route::get('/research-proposals', [StudentResearchProposalController::class, 'index']);
        Route::post('/research-proposals', [StudentResearchProposalController::class, 'store']);
        Route::get('/research-proposals/{id}', [StudentResearchProposalController::class, 'show'])
            ->whereNumber('id');
        Route::put('/research-proposals/{id}', [StudentResearchProposalController::class, 'update'])
            ->whereNumber('id');
        Route::delete('/research-proposals/{id}', [StudentResearchProposalController::class, 'destroy'])
            ->whereNumber('id');

        // Research proposal documents.
        Route::post(
            '/research-proposals/{id}/document',
            [StudentResearchProposalDocumentController::class, 'upload']
        )->whereNumber('id');

        Route::get(
            '/research-proposals/{id}/document',
            [StudentResearchProposalDocumentController::class, 'view']
        )->whereNumber('id');

        Route::get(
            '/research-proposals/{id}/document/download',
            [StudentResearchProposalDocumentController::class, 'download']
        )->whereNumber('id');

        Route::delete(
            '/research-proposals/{id}/document',
            [StudentResearchProposalDocumentController::class, 'destroy']
        )->whereNumber('id');

        // Student CV.
        Route::get('/cv', [StudentCvController::class, 'show']);
        Route::post('/cv', [StudentCvController::class, 'upload']);
        Route::get('/cv/download', [StudentCvController::class, 'download']);
        Route::delete('/cv', [StudentCvController::class, 'destroy']);

        // Account settings.
        Route::put('/account', [AccountSettingsController::class, 'update']);
        Route::put('/account/password', [AccountSettingsController::class, 'changePassword'])
            ->middleware('throttle:5,1');

        // OpenAI chat. The API key remains server-side.
        Route::post('/ai/chat', OpenAiChatController::class)
            ->middleware('throttle:10,1');

        // Proposal-based professor discovery using the updated OpenAI service.
        // The endpoint remains unchanged for existing Flutter clients.
        Route::post(
            '/universities/{university}/matching-professors',
            [ProfessorMatchingController::class, 'discover']
        )->whereNumber('university')->middleware('throttle:3,10');
    });
});

// Preserve the existing extra proposal routes.
require __DIR__.'/scholarmatch_research_routes.php';
