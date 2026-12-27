<?php

namespace App\Services\Game;

use App\Models\Friendship;
use App\Models\User;

class FriendService
{
    public function between(User $a, User $b): ?Friendship
    {
        return Friendship::query()
            ->where(fn ($q) => $q->where('requester_id', $a->id)->where('receiver_id', $b->id))
            ->orWhere(fn ($q) => $q->where('requester_id', $b->id)->where('receiver_id', $a->id))
            ->first();
    }

    public function areFriends(User $a, User $b): bool
    {
        return $this->between($a, $b)?->status === 'accepted';
    }

    /** none | friend | pending_out | pending_in */
    public function relation(User $me, User $other): string
    {
        $f = $this->between($me, $other);

        if ($f === null) {
            return 'none';
        }

        if ($f->status === 'accepted') {
            return 'friend';
        }

        return (int) $f->requester_id === (int) $me->id ? 'pending_out' : 'pending_in';
    }
}
