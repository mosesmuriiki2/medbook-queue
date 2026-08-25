<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'message' => 'Medbook queue assessment API. See /api/queue and /api/customers.',
    ]);
});
