// Append to routes/api.php OUTSIDE existing auth-only groups.
// Laravel automatically adds /api prefix.
Route::prefix('v1')->group(function () {
    Route::get('/universities', [\App\Http\Controllers\Api\V1\UniversityController::class, 'index']);
    Route::get('/universities/{university}', [\App\Http\Controllers\Api\V1\UniversityController::class, 'show'])
        ->whereNumber('university');
});
