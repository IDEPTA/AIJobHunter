<?php

declare(strict_types=1);

use App\Http\Controllers\Api\VacancyBatchController;
use App\Http\Middleware\AuthenticateChatGpt;
use Illuminate\Support\Facades\Route;

Route::post('v1/vacancy-batches', VacancyBatchController::class)
    ->middleware([AuthenticateChatGpt::class, 'throttle:60,1'])
    ->name('vacancy-batches.store');
