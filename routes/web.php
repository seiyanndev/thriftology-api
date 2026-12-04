<?php

use Illuminate\Support\Facades\Route;

// An API only: the root just says what this is. Health checks use /up.
Route::get('/', fn () => response()->json([
    'name' => 'Thriftology API',
    'docs' => 'https://github.com/seiyanndev/thriftology-api#endpoints',
]));
