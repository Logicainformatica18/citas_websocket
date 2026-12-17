<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/
use App\Http\Controllers\AI\DashboardAIController;
use App\Http\Controllers\AI\AITrainingController;
use App\Http\Controllers\CourseController;

// Entrenamiento de VERA: genera y ejecuta SQL. Solo administradores con sesión.
Route::prefix('ai')->middleware(['auth:web', 'permission:administrar', 'throttle:30,1'])->group(function () {
    Route::post('/training/start', [AITrainingController::class, 'startTraining']);
    Route::post('/training/test', [AITrainingController::class, 'testSql']);
    Route::post('/training/finalize', [AITrainingController::class, "finalizeTraining"]);
});
// Chat de VERA: ejecuta los SQL guardados y gasta crédito de IA. Solo con sesión.
Route::prefix('ai')->middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::get('/suggestions', [DashboardAIController::class, 'suggestions']);
      Route::post('/chat', [DashboardAIController::class, 'chat']);
        // 🎙️ Voz → texto (transcripción)
    Route::post('voice/transcribe', [DashboardAIController::class, 'transcribe']);

    // 🗣️ Texto → voz (TTS)
    Route::post('voice/speak', [DashboardAIController::class, 'speak']);

    // 📎 Análisis de archivos
    Route::post('file/analyze', [DashboardAIController::class, 'analyzeFile']);
});
Route::get('/courses/list', [CourseController::class, 'listAll']);

// Ingesta de sílabos aprobados desde silabos_v2 (servidor a servidor, autenticado con X-Api-Key).
Route::post('/silabos/ingest', [\App\Http\Controllers\Api\SyllabusIngestController::class, 'store'])
    ->middleware(['ingest.key', 'throttle:120,1'])
    ->name('api.silabos.ingest');
require __DIR__.'/api/auth.php';

Route::middleware('auth:sanctum')->group(function () {

    require __DIR__.'/api/users.php';
    require __DIR__.'/api/dashboards.php';
    require __DIR__.'/api/dashboard_widgets.php';
    require __DIR__.'/api/dashboard_sections.php';

    require __DIR__.'/api/ai_metrics.php';
    require __DIR__.'/api/ai_sources.php';
    require __DIR__.'/api/misc.php';
});
