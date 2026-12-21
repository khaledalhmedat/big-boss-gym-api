<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Nutrition\ListActiveRequest;
use App\Modules\Gym\Http\Requests\Nutrition\SaveFoodRequest;
use App\Modules\Gym\Http\Requests\Training\ActiveRequest;
use App\Modules\Gym\Http\Resources\FoodResource;
use App\Modules\Gym\Repositories\FoodRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F10 — the food library (admins and coaches). Plain CRUD, so no service class. */
class FoodController
{
    public function __construct(private readonly FoodRepository $foods) {}

    public function index(ListActiveRequest $request): AnonymousResourceCollection
    {
        return FoodResource::collection($this->foods->paginate(
            $request->validated('q'),
            $request->validated('active'),
            $request->perPage(),
            $request->page(),
        ));
    }

    public function store(SaveFoodRequest $request): JsonResponse
    {
        return (new FoodResource($this->foods->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveFoodRequest $request, int $food): FoodResource
    {
        return new FoodResource($this->foods->update($this->foods->findOrFail($food), $request->validated()));
    }

    /** An inactive food stays in existing meals but cannot be added to new ones. */
    public function setActive(ActiveRequest $request, int $food): FoodResource
    {
        return new FoodResource($this->foods->update($this->foods->findOrFail($food), ['active' => $request->boolean('active')]));
    }
}
