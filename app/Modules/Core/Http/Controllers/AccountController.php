<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Http\Requests\Account\ChangePasswordRequest;
use App\Modules\Core\Http\Requests\Account\UpdateProfileRequest;
use App\Modules\Core\Http\Resources\MeResource;
use App\Modules\Core\Http\Resources\UserResource;
use App\Modules\Core\Services\AccountService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** F01 — the signed-in user's own account (/me). */
class AccountController
{
    public function __construct(private readonly AccountService $accounts) {}

    public function show(Request $request): MeResource
    {
        return new MeResource($request->user());
    }

    public function update(UpdateProfileRequest $request): UserResource
    {
        return new UserResource($this->accounts->updateProfile($request->user(), $request->toDto()));
    }

    public function updatePassword(ChangePasswordRequest $request): Response
    {
        $this->accounts->changePassword(
            $request->user(),
            $request->string('current_password')->toString(),
            $request->string('new_password')->toString(),
        );

        return response()->noContent();
    }
}
