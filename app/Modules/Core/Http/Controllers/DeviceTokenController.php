<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Http\Requests\Account\StoreDeviceTokenRequest;
use App\Modules\Core\Services\DeviceTokenService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** F01 — FCM registration tokens of the signed-in user's devices. */
class DeviceTokenController
{
    public function __construct(private readonly DeviceTokenService $deviceTokens) {}

    public function store(StoreDeviceTokenRequest $request): Response
    {
        $this->deviceTokens->register(
            $request->user(),
            $request->string('token')->toString(),
            $request->platform(),
        );

        return response()->noContent();
    }

    public function destroy(Request $request, string $token): Response
    {
        $this->deviceTokens->remove($request->user(), $token);

        return response()->noContent();
    }
}
