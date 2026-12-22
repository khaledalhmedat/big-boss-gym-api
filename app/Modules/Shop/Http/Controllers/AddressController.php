<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Http\Requests\SaveAddressRequest;
use App\Modules\Shop\Http\Resources\AddressResource;
use App\Modules\Shop\Repositories\AddressRepository;
use App\Modules\Shop\Services\AddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** F14 — the signed-in user's address book. */
class AddressController
{
    public function __construct(
        private readonly AddressService $service,
        private readonly AddressRepository $addresses,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return AddressResource::collection($this->addresses->forUser($request->user()));
    }

    public function store(SaveAddressRequest $request): JsonResponse
    {
        return (new AddressResource($this->service->create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveAddressRequest $request, int $address): AddressResource
    {
        $model = $this->addresses->findForUserOrFail($request->user(), $address);

        return new AddressResource($this->service->update($model, $request->validated()));
    }

    public function destroy(Request $request, int $address): Response
    {
        $this->service->delete($this->addresses->findForUserOrFail($request->user(), $address));

        return response()->noContent();
    }
}
