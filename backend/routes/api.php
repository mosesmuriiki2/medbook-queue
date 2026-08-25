<?php

use App\Http\Controllers\Api\CustomerController;
use Illuminate\Support\Facades\Route;

Route::get('/customers', [CustomerController::class, 'index']);
Route::post('/customers', [CustomerController::class, 'store']);
Route::patch('/customers/{customer}/status', [CustomerController::class, 'updateStatus']);

Route::get('/queue', [CustomerController::class, 'queue']);
Route::get('/queue/next', [CustomerController::class, 'next']);
