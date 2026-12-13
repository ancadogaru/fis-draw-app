<?php

use App\Http\Controllers\AuditEventController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CeremonyController;
use App\Http\Controllers\DrawController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\OperationsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$id = '[0-9A-Za-z]{26}';

Route::get('/health/live', [HealthController::class, 'live']);
Route::get('/health/ready', [HealthController::class, 'ready']);

Route::post('/auth/token', [AuthController::class, 'token'])->middleware('throttle:10,1');

// The brief's endpoints.
Route::post('/draws', [DrawController::class, 'store'])->middleware('auth:sanctum');
Route::get('/draws/{id}', [DrawController::class, 'show'])->where('id', $id);

Route::get('/draws', [DrawController::class, 'index']);
Route::get('/draws/{id}/verify', [DrawController::class, 'verify'])->where('id', $id);
Route::get('/signing-key', [MetaController::class, 'signingKey']);
Route::get('/athletes', [MetaController::class, 'athletes']);
Route::get('/seeding-types', [MetaController::class, 'seedingTypes']);
Route::get('/rule-sets', [MetaController::class, 'ruleSets']);
Route::get('/ceremonies/{id}', [CeremonyController::class, 'show'])->where('id', $id);

Route::middleware('auth:sanctum')->group(function () use ($id) {
    Route::post('/draws/offline', [DrawController::class, 'importOffline']);
    Route::post('/draws/manual', [DrawController::class, 'storeManual']);
    Route::post('/draws/{id}/acknowledge', [DrawController::class, 'acknowledge'])->where('id', $id);
    Route::post('/draws/{id}/supersede', [DrawController::class, 'supersede'])->where('id', $id);

    Route::post('/ceremonies', [CeremonyController::class, 'store']);
    Route::post('/ceremonies/{id}/open', [CeremonyController::class, 'open'])->where('id', $id);
    Route::post('/ceremonies/{id}/trigger', [CeremonyController::class, 'trigger'])->where('id', $id);
    Route::post('/ceremonies/{id}/reveal', [CeremonyController::class, 'reveal'])->where('id', $id);

    Route::post('/rule-sets', [MetaController::class, 'storeRuleSet']);
    Route::get('/operations', OperationsController::class);
    Route::get('/audit-events', [AuditEventController::class, 'index']);
    Route::get('/audit-events/actors', [AuditEventController::class, 'actors']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', fn (Request $r) => $r->user()->only('id', 'name', 'email', 'role'));
});
