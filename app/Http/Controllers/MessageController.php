<?php

namespace App\Http\Controllers;

use App\Models\StaffMessage;
use App\Services\MessageService;
use Illuminate\Http\Request;

/** Messages between the people of the shop (the envelope in the header). */
class MessageController extends Controller
{
    public function __construct(private readonly MessageService $messages)
    {
    }

    public function index(Request $request)
    {
        $user     = $request->user();
        $contacts = $this->messages->contacts($user);

        // Without a choice: the first unread conversation, otherwise the shop-wide one
        $peer = (string) $request->query('with', $contacts->firstWhere('unread', '>', 0)?->peer ?? StaffMessage::EVERYONE);
        abort_unless($contacts->has($peer), 404);

        $list = StaffMessage::query()->conversation($user, $peer)->orderByDesc('sent_at')->orderByDesc('id')->limit(200)->get()->reverse()->values();
        $this->messages->markRead($user, $peer);
        $contacts[$peer]->unread = 0;

        return view('pages.messages', [
            'contacts' => $contacts, 'peer' => $peer, 'current' => $contacts[$peer], 'messages' => $list,
            'lastId'   => (int) $list->max('id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'to'   => ['required', 'string', 'max:36'],
            'body' => ['required', 'string', 'max:1000'],
        ], ['body.required' => 'Write a message first.']);

        $contact = $this->messages->contacts($request->user())->get($data['to']);
        abort_unless($contact?->active, 422, 'This person cannot receive messages.');

        $this->messages->send($request->user(), $data['to'], trim($data['body']));

        return response()->json(['ok' => true]);
    }

    /** What is new in the open conversation, and the unread counts of the others. */
    public function fresh(Request $request)
    {
        $data = $request->validate(['with' => ['required', 'string', 'max:36'], 'after' => ['required', 'integer', 'min:0']]);
        $user = $request->user();
        $list = StaffMessage::query()->conversation($user, $data['with'])->where('id', '>', $data['after'])->orderBy('id')->limit(200)->get();

        if ($list->isNotEmpty()) {
            $this->messages->markRead($user, $data['with']);
        }

        return response()->json([
            'html'   => $list->map(fn ($m) => view('partials.message-bubble', ['m' => $m, 'showName' => $data['with'] === StaffMessage::EVERYONE])->render())->implode(''),
            'last'   => (int) ($list->max('id') ?? $data['after']),
            'unread' => (object) $this->messages->unread($user),
        ]);
    }
}
