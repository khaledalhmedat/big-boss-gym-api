<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\BroadcastRequest;
use App\Modules\Gym\Services\BroadcastService;
use Illuminate\Http\JsonResponse;

/** F12 — POST /notifications/broadcast (admin). */
class BroadcastController
{
    public function __construct(private readonly BroadcastService $service) {}

    /** → { data: { recipients } } */
    public function __invoke(BroadcastRequest $request): JsonResponse
    {
        return response()->json(['data' => ['recipients' => $this->service->send($request->validated())]], 201);
    }
}
