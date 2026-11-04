<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\McpLoginController;

Route::get('/login', [McpLoginController::class, 'show'])->name('login');
Route::post('/login', [McpLoginController::class, 'store'])->middleware('throttle:6,1')->name('login.store');
Route::post('/logout', [McpLoginController::class, 'destroy'])->middleware('auth')->name('logout');
Route::get('/mcp/connected', [McpLoginController::class, 'connected'])->middleware('auth')->name('mcp.connected');

Route::get('/', function () {
    return view('welcome');
});
