<?php

use App\Mcp\Servers\JobHunterServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

Route::middleware('throttle:30,1')->group(function (): void {
    Mcp::oauthRoutes();
});

Route::middleware('throttle:60,1')->group(function (): void {
    Mcp::web('/mcp', JobHunterServer::class)
        ->middleware(['auth:api', CheckToken::using('mcp:use')])
        ->name('mcp.job-hunter');
});
