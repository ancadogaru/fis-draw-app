<?php

use App\Http\Controllers\DrawController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health/live', [HealthController::class, 'live']);
Route::get('/health/ready', [HealthController::class, 'ready']);

Route::post('/draws', [DrawController::class, 'store'])->middleware('auth:sanctum');
Route::get('/draws/{id}', [DrawController::class, 'show'])->where('id', '[0-9A-Za-z]{26}');
