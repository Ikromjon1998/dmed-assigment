<?php

use Illuminate\Support\Facades\Route;

// This service is API-only. The web routes just serve the API documentation.
Route::redirect('/', '/docs');

Route::view('/docs', 'docs')->name('docs');

Route::get('/openapi.yaml', fn () => response()->file(
    base_path('docs/openapi.yaml'),
    ['Content-Type' => 'application/yaml'],
))->name('docs.spec');
