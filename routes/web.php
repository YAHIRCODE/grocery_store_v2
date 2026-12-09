<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // En producción el front compilado se copia a public/ como spa.html.
    if (file_exists(public_path('spa.html'))) {
        return response()->file(public_path('spa.html'));
    }

    return view('welcome');
});

// React Router maneja rutas como /inventory o /supplier-notes desde el SPA.
Route::fallback(function () {
    if (file_exists(public_path('spa.html'))) {
        return response()->file(public_path('spa.html'));
    }

    abort(404);
});
