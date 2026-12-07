<?php

namespace Kabinet\Laravel;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** The signed-in user's notifications, newest first. Another user's are "not found". */
final class NotificationController
{
    public function index(Request $request): array
    {
        $user = $request->user();

        return [
            'data' => StoredNotification::of($user)->limit(50)->get()->map(Notification::item(...))->all(),
            'meta' => ['unread' => StoredNotification::of($user)->whereNull('read_at')->count()],
        ];
    }

    /** Idempotent: a notification already read keeps its `read_at`. */
    public function read(Request $request, string $id): Response
    {
        Str::isUuid($id) || abort(404);
        (StoredNotification::of($request->user())->find($id) ?? abort(404))->markAsRead();

        return response()->noContent();
    }

    public function readAll(Request $request): Response
    {
        StoredNotification::of($request->user())->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }
}
