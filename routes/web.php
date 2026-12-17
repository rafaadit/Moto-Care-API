<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn()=>response()->json(['name'=>'MotoCare API','version'=>'1.0','health'=>'/api/v1/health','documentation'=>'/api/documentation']));
Route::get('/api/documentation', function() {
    abort_unless(app()->environment(['local','testing']) || config('motocare.public_docs'),404);
    return response()->view('api-docs');
});
Route::get('/api/openapi.json', function() {
    abort_unless(app()->environment(['local','testing']) || config('motocare.public_docs'),404);
    return response()->file(base_path('docs/openapi.json'),['Content-Type'=>'application/json']);
});
