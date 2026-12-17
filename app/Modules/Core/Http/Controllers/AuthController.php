<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Http\Requests\Auth\ActivateAccountRequest;
use App\Modules\Core\Http\Requests\Auth\LoginRequest;
use App\Modules\Core\Http\Requests\Auth\RegisterRequest;
use App\Modules\Core\Http\Resources\AuthTokenResource;
use App\Modules\Core\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** F01 — login, self-registration (customers), activation (coaches/players), logout. */
class AuthController
{
    public function __construct(private readonly AuthService $auth) {}

    public function login(LoginRequest $request): AuthTokenResource
    {
        return new AuthTokenResource($this->auth->login($request->toDto()));
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        return (new AuthTokenResource($this->auth->register($request->toDto())))
            ->response()
            ->setStatusCode(201);
    }

    public function activate(ActivateAccountRequest $request): AuthTokenResource
    {
        return new AuthTokenResource($this->auth->activate($request->toDto()));
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request->user());

        return response()->noContent();
    }
}
