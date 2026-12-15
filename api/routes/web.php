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
// Swagger UI: its scripts only from the pinned CDN files and the one inline call (by hash, see the view).
Route::get('/docs', fn () => response()->view('swagger')->header('Content-Security-Policy', implode('; ', [
    "default-src 'self'",
    "script-src 'self' https://unpkg.com 'sha256-KNGGFXMDNFrQTliHpd5+F2i6ADP2u4T4gMVED0KMC+M='",
    "style-src 'self' https://unpkg.com 'unsafe-inline'",
    "img-src 'self' data:",
    "connect-src 'self'",
    "object-src 'none'",
    "base-uri 'none'",
    "frame-ancestors 'none'",
])));
