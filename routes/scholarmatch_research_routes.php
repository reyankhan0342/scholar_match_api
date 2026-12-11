<?php

use App\Http\Controllers\Api\V1\ProfessorMatchingController;
use App\Http\Controllers\Api\V1\ProposalWorkspaceController;
use Illuminate\Support\Facades\Route;

// Loaded from routes/api.php, which automatically adds the /api prefix.
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('matching-proposals', [ProposalWorkspaceController::class, 'index']);
    Route::post('matching-proposals', [ProposalWorkspaceController::class, 'store']);
    Route::put('matching-proposals/{id}', [ProposalWorkspaceController::class, 'update'])
        ->whereNumber('id');
    Route::delete('matching-proposals/{id}', [ProposalWorkspaceController::class, 'destroy'])
        ->whereNumber('id');

    // This intentionally replaces the earlier professor route implementation.
    Route::post('universities/{university}/matching-professors',
        [ProfessorMatchingController::class, 'discover'])
        ->whereNumber('university')->middleware('throttle:3,10');
});
