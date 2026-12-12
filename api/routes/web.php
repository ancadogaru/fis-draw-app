<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'service' => 'FIS draw API',
    'openapi' => url('/openapi.yaml'),
    'docs' => url('/docs'),
]));

// spec/ sits next to api/ in the repository and inside the app directory in the image.
Route::get('/openapi.yaml', fn () => response(file_get_contents(
    is_file(base_path('spec/openapi.yaml')) ? base_path('spec/openapi.yaml') : base_path('../spec/openapi.yaml')
), 200, ['Content-Type' => 'application/yaml']));
Route::view('/docs', 'swagger');
