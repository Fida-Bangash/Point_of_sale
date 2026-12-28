<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A message from one person of the shop to another, or to everyone (no recipient). People are kept by uuid, not
 * by id: a private message whose recipient is unknown on some PC must never look like a message to everyone.
 */
#[Fillable(['sender_uuid', 'sender_name', 'recipient_uuid', 'body', 'sent_at'])]
class StaffMessage extends Model
{
    use Syncable;

    public const EVERYONE = 'all';

    public const SYNC_COLUMNS = ['sender_uuid', 'sender_name', 'recipient_uuid', 'body', 'sent_at'];

    /** Matches 'staff_messages' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /** Messages this person may read: to everyone, to them, or written by them. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('recipient_uuid')
            ->orWhere('recipient_uuid', $user->uuid)->orWhere('sender_uuid', $user->uuid));
    }

    /** The conversation of $user with one person, or the shop-wide one. */
    public function scopeConversation(Builder $q, User $user, string $peer): Builder
    {
        return $peer === self::EVERYONE
            ? $q->whereNull('recipient_uuid')
            : $q->where(fn ($w) => $w
                ->where(fn ($a) => $a->where('sender_uuid', $user->uuid)->where('recipient_uuid', $peer))
                ->orWhere(fn ($b) => $b->where('sender_uuid', $peer)->where('recipient_uuid', $user->uuid)));
    }

    /** Whose conversation this belongs to, seen by $user. */
    public function peerFor(User $user): string
    {
        return match (true) {
            $this->recipient_uuid === null             => self::EVERYONE,
            $this->sender_uuid === $user->uuid         => $this->recipient_uuid,
            default                                    => $this->sender_uuid,
        };
    }
}
