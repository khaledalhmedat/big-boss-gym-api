<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Http\Requests\Notifications\ListNotificationsRequest;
use App\Modules\Core\Http\Resources\NotificationResource;
use App\Modules\Core\Repositories\NotificationRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** F12 — every signed-in user reads their own notifications. */
class NotificationController
{
    public function __construct(private readonly NotificationRepository $notifications) {}

    public function index(ListNotificationsRequest $request): AnonymousResourceCollection
    {
        return NotificationResource::collection($this->notifications->forUser(
            $request->user(),
            $request->unreadOnly(),
            $request->perPage(),
            $request->page(),
        ));
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['count' => $this->notifications->unreadCount($request->user())]]);
    }

    /**
     * Wrapped by hand: Laravel does not add { data } around a resource that has its own
     * "data" field, and a notification has one.
     */
    public function markRead(Request $request, int $notification): JsonResponse
    {
        $read = $this->notifications->markRead($this->notifications->findForUserOrFail($request->user(), $notification));

        return response()->json(['data' => (new NotificationResource($read))->resolve($request)]);
    }

    public function markAllRead(Request $request): Response
    {
        $this->notifications->markAllRead($request->user());

        return response()->noContent();
    }
}
