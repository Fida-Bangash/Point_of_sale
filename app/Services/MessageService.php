<?php

namespace App\Services;

use App\Models\StaffMessage;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Messages between the shop's people: who can be written to, what is unread, sending and reading. */
class MessageService
{
    /** Older messages never count as unread (a newly installed PC downloads the whole history). */
    private const UNREAD_DAYS = 30;

    /** @return array<string, int> peer => unread messages */
    public function unread(User $user): array
    {
        $read = DB::table('message_reads')->where('user_id', $user->id)->pluck('last_id', 'peer');

        // Someone who answered has read what came before, also when the answer was written on another PC
        $answered = StaffMessage::query()->where('sender_uuid', $user->uuid)
            ->selectRaw('recipient_uuid, MAX(id) AS last')->groupBy('recipient_uuid')->get()
            ->mapWithKeys(fn ($m) => [$m->recipient_uuid ?? StaffMessage::EVERYONE => (int) $m->last]);

        return StaffMessage::query()->visibleTo($user)->where('sender_uuid', '!=', $user->uuid)
            ->where('sent_at', '>=', max(now()->subDays(self::UNREAD_DAYS), $user->created_at ?? now()->subDays(self::UNREAD_DAYS)))
            ->get(['id', 'sender_uuid', 'recipient_uuid'])
            ->groupBy(fn (StaffMessage $m) => $m->peerFor($user))
            ->map(fn (Collection $list, string $peer) => $list->where('id', '>', max((int) ($read[$peer] ?? 0), $answered[$peer] ?? 0))->count())
            ->filter()->all();
    }

    /**
     * Everyone this person can write to, the newest conversation first ("Everyone" always on top).
     *
     * @return Collection<string, object> peer => {peer, name, initials, role, last, unread}
     */
    public function contacts(User $user): Collection
    {
        $lastIds = StaffMessage::query()->visibleTo($user)
            ->selectRaw('sender_uuid, recipient_uuid, MAX(id) AS last')->groupBy('sender_uuid', 'recipient_uuid')->get()
            ->groupBy(fn (StaffMessage $m) => $m->peerFor($user))->map(fn ($g) => (int) $g->max('last'));
        $last    = StaffMessage::query()->whereKey($lastIds->values())->get()->keyBy(fn (StaffMessage $m) => $m->peerFor($user));
        $unread  = $this->unread($user);

        $people = User::query()->where('uuid', '!=', $user->uuid)
            ->where(fn ($q) => $q->whereIn('uuid', $last->keys())
                ->orWhere(fn ($a) => $a->where('is_active', true)
                    ->when(! $user->isSuperAdmin(), fn ($s) => $s->where('role', '!=', 'super_admin'))))
            ->orderBy('name')->get()
            ->map(fn (User $u) => (object) [
                'peer' => $u->uuid, 'name' => $u->name, 'initials' => $u->initials(),
                'role' => $u->roleLabel() . ($u->is_active ? '' : ', not active'), 'active' => $u->is_active,
            ])
            ->sortByDesc(fn ($c) => $lastIds[$c->peer] ?? 0);

        return collect([(object) ['peer' => StaffMessage::EVERYONE, 'name' => 'Everyone', 'initials' => null, 'role' => 'The whole shop', 'active' => true]])
            ->concat($people)
            ->each(function ($c) use ($last, $unread) {
                $c->last   = $last[$c->peer] ?? null;
                $c->unread = $unread[$c->peer] ?? 0;
            })
            ->keyBy('peer');
    }

    public function send(User $from, string $peer, string $body): StaffMessage
    {
        return StaffMessage::create([
            'sender_uuid'    => $from->uuid,
            'sender_name'    => $from->name,
            'recipient_uuid' => $peer === StaffMessage::EVERYONE ? null : $peer,
            'body'           => $body,
            'sent_at'        => now(),
        ]);
    }

    public function markRead(User $user, string $peer): void
    {
        DB::table('message_reads')->upsert(
            [['user_id' => $user->id, 'peer' => $peer, 'last_id' => (int) StaffMessage::query()->conversation($user, $peer)->max('id')]],
            ['user_id', 'peer'],
            ['last_id']
        );
    }
}
