<?php

namespace App\Http\Controllers;

use App\Services\MessageService;
use App\Services\NotificationService;
use Illuminate\Http\Request;

/** The bell in the header and its page. */
class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    public function index(Request $request)
    {
        return view('pages.notifications', ['items' => $this->notifications->for($request->user(), fresh: true)]);
    }

    /** Fresh numbers for the header, asked for after every sync. */
    public function header(Request $request, MessageService $messages)
    {
        $items = $this->notifications->for($request->user(), fresh: true);

        return response()->json([
            'messages'      => array_sum($messages->unread($request->user())),
            'notifications' => count(array_filter($items, fn ($n) => $n['unread'])),
            'html'          => view('partials.notification-list', ['items' => array_slice($items, 0, 8)])->render(),
        ]);
    }

    /** Clicking a notification: it is read, and its page opens. */
    public function open(Request $request, string $key)
    {
        $item = collect($this->notifications->for($request->user()))->firstWhere('key', $key);
        $this->notifications->markRead($request->user(), $key);

        return redirect($item['url'] ?? route('notifications'));
    }

    public function readAll(Request $request)
    {
        $this->notifications->markRead($request->user());

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
