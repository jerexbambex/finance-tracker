<?php

namespace App\Http\Controllers\Api;

use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['perPage' => ['nullable', 'integer', 'min:1', 'max:100'], 'unreadOnly' => ['nullable', 'boolean']]);
        $user = $request->user();

        $page = ($request->boolean('unreadOnly') ? $user->unreadNotifications() : $user->notifications())
            ->paginate((int) $request->input('perPage', 20));

        return response()->apiSuccess(
            $page->getCollection()->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'type' => class_basename($notification->type),
                'data' => CamelKeys::apply($notification->data),
                'readAt' => $notification->read_at?->toIso8601String(),
                'createdAt' => $notification->created_at?->toIso8601String(),
            ])->values(),
            pagination: [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => $page->lastPage(),
                'unreadCount' => $user->unreadNotifications()->count(),
            ],
        );
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return response()->apiSuccess(message: 'Marked as read.');
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->apiSuccess(message: 'All marked as read.');
    }
}
