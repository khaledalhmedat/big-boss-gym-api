<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Progress\ListMeasurementsRequest;
use App\Modules\Gym\Http\Requests\Progress\StoreMeasurementRequest;
use App\Modules\Gym\Http\Requests\Progress\StorePhotoRequest;
use App\Modules\Gym\Http\Resources\LatestMeasurementResource;
use App\Modules\Gym\Http\Resources\MeasurementResource;
use App\Modules\Gym\Http\Resources\PhotoResource;
use App\Modules\Gym\Repositories\MeasurementRepository;
use App\Modules\Gym\Repositories\PhotoRepository;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Services\MeasurementService;
use App\Modules\Gym\Services\PhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** F07 — measurements and progress photos (admins and coaches). */
class ProgressController
{
    public function __construct(
        private readonly MeasurementService $measurementService,
        private readonly PhotoService $photoService,
        private readonly MeasurementRepository $measurements,
        private readonly PhotoRepository $photos,
        private readonly PlayerRepository $players,
    ) {}

    /** GET /measurements — the latest measurement of each player. */
    public function latest(ListMeasurementsRequest $request): AnonymousResourceCollection
    {
        return LatestMeasurementResource::collection(
            $this->measurements->latestPerPlayer($request->validated('q'), $request->perPage(), $request->page()),
        );
    }

    /** GET /players/{id}/measurements — newest first, plus latest_delta. Not paginated. */
    public function measurements(int $player): AnonymousResourceCollection
    {
        $list = $this->measurements->forPlayer($this->players->findOrFail($player)->id);

        return MeasurementResource::collection($list)
            ->additional(['latest_delta' => $this->measurementService->latestDelta($list)]);
    }

    public function storeMeasurement(StoreMeasurementRequest $request, int $player): JsonResponse
    {
        $measurement = $this->measurementService->create($this->players->findOrFail($player), $request->validated());

        return (new MeasurementResource($measurement))->response()->setStatusCode(201);
    }

    /** GET /players/{id}/photos — { data: [photo] } without pagination. */
    public function photos(int $player): AnonymousResourceCollection
    {
        return PhotoResource::collection($this->photos->forPlayer($this->players->findOrFail($player)->id));
    }

    public function storePhoto(StorePhotoRequest $request, int $player): JsonResponse
    {
        $photo = $this->photoService->upload(
            $this->players->findOrFail($player),
            $request->file('image'),
            $request->safe()->except('image'),
        );

        return (new PhotoResource($photo))->response()->setStatusCode(201);
    }

    public function destroyPhoto(int $photo): Response
    {
        $this->photoService->delete($this->photos->findOrFail($photo));

        return response()->noContent();
    }
}
