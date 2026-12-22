<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Enums\StocktakeType;
use App\Modules\Shop\Http\Requests\CountLineRequest;
use App\Modules\Shop\Http\Requests\InventoryRequest;
use App\Modules\Shop\Http\Requests\MovementsRequest;
use App\Modules\Shop\Http\Requests\NoteRequest;
use App\Modules\Shop\Http\Requests\PostStocktakeRequest;
use App\Modules\Shop\Http\Requests\StartStocktakeRequest;
use App\Modules\Shop\Http\Requests\StocktakeListRequest;
use App\Modules\Shop\Http\Requests\WriteOffRequest;
use App\Modules\Shop\Http\Resources\MovementResource;
use App\Modules\Shop\Http\Resources\StocktakeLineResource;
use App\Modules\Shop\Http\Resources\StocktakeResource;
use App\Modules\Shop\Http\Resources\VariantResource;
use App\Modules\Shop\Repositories\InventoryRepository;
use App\Modules\Shop\Services\InventoryService;
use App\Support\Http\Requests\PageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F15 §17.2 — inventory, movements, write-offs and stocktakes (admin). */
class InventoryController
{
    public function __construct(
        private readonly InventoryService $service,
        private readonly InventoryRepository $inventory,
    ) {}

    /** Variants with balances, plus totals.value_usd at the top level. */
    public function index(InventoryRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        return VariantResource::collection($this->inventory->inventory($filters, $request->perPage(), $request->page()))
            ->additional(['totals' => ['value_usd' => $this->inventory->valueUsd($filters)]]);
    }

    public function defective(PageRequest $request): AnonymousResourceCollection
    {
        return VariantResource::collection($this->inventory->defective($request->perPage(), $request->page()));
    }

    public function movements(MovementsRequest $request): AnonymousResourceCollection
    {
        return MovementResource::collection($this->inventory->movements($request->validated(), $request->perPage(), $request->page()));
    }

    public function writeOff(WriteOffRequest $request): JsonResponse
    {
        $movement = $this->service->writeOff((int) $request->validated('variant_id'), (int) $request->validated('qty'), $request->validated('reason'));

        return (new MovementResource($movement->load(['variant.product:id,name', 'creator:id,name'])))->response()->setStatusCode(201);
    }

    // ---- Stocktakes ---------------------------------------------------------

    public function stocktakes(StocktakeListRequest $request): AnonymousResourceCollection
    {
        return StocktakeResource::collection($this->inventory->stocktakes($request->validated('status'), $request->perPage(), $request->page()));
    }

    public function startStocktake(StartStocktakeRequest $request): JsonResponse
    {
        $stocktake = $this->service->startStocktake(StocktakeType::from($request->validated('type')), $request->validated('note'));

        return (new StocktakeResource($stocktake))->response()->setStatusCode(201);
    }

    public function showStocktake(int $stocktake): StocktakeResource
    {
        return new StocktakeResource($this->inventory->findStocktakeOrFail($stocktake, withLines: true));
    }

    public function countLine(CountLineRequest $request, int $stocktake, int $variant): StocktakeLineResource
    {
        return new StocktakeLineResource($this->service->count(
            $this->inventory->findStocktakeOrFail($stocktake),
            $variant,
            (int) $request->validated('counted'),
        ));
    }

    /** → the stocktake (posted) + movements_count. */
    public function postStocktake(PostStocktakeRequest $request, int $stocktake): JsonResponse
    {
        [$posted, $count] = $this->service->post($this->inventory->findStocktakeOrFail($stocktake), $request->reasonsByVariant());

        return response()->json(['data' => (new StocktakeResource($posted))->resolve($request) + ['movements_count' => $count]]);
    }

    public function cancelStocktake(NoteRequest $request, int $stocktake): StocktakeResource
    {
        return new StocktakeResource($this->service->cancel($this->inventory->findStocktakeOrFail($stocktake), $request->validated('note')));
    }
}
