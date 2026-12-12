<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'service' => 'FIS draw API',
    'openapi' => url('/openapi.yaml'),
    'docs' => url('/docs'),
]));

Route::get('/openapi.yaml', fn () => response(file_get_contents(base_path('spec/openapi.yaml')), 200, ['Content-Type' => 'application/yaml']));
Route::view('/docs', 'swagger');
