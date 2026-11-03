<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVacancyBatchRequest;
use App\Models\User;
use App\Services\VacancyBatchService;
use Illuminate\Http\JsonResponse;

/** Принять результаты поиска ChatGPT для одного пользователя. */
class VacancyBatchController extends Controller
{
    public function __invoke(
        StoreVacancyBatchRequest $request,
        VacancyBatchService $service
    ): JsonResponse {
        $user = User::findOrFail($request->validated('user_id'));

        return response()->json([
            'data' => $service->store($user, $request->validated('vacancies')),
        ]);
    }
}
