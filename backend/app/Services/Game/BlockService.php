<?php

namespace App\Services\Game;

use App\Models\Block;
use App\Models\Friendship;
use App\Models\GameInvite;
use App\Models\User;

class BlockService
{
    /** Vrai si l'un a bloqué l'autre (dans un sens ou dans l'autre). */
    public function either(User $a, User $b): bool
    {
        return Block::query()
            ->where(fn ($q) => $q->where('blocker_id', $a->id)->where('blocked_id', $b->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b->id)->where('blocked_id', $a->id))
            ->exists();
    }

    /** Ids à masquer pour cet utilisateur (ceux qu'il a bloqués et ceux qui l'ont bloqué). */
    public function hiddenIds(User $u): array
    {
        return Block::query()->where('blocker_id', $u->id)->pluck('blocked_id')
            ->merge(Block::query()->where('blocked_id', $u->id)->pluck('blocker_id'))
            ->unique()->values()->all();
    }

    public function block(User $me, User $target): void
    {
        Block::firstOrCreate(['blocker_id' => $me->id, 'blocked_id' => $target->id]);

        Friendship::query()
            ->where(fn ($q) => $q->where('requester_id', $me->id)->where('receiver_id', $target->id))
            ->orWhere(fn ($q) => $q->where('requester_id', $target->id)->where('receiver_id', $me->id))
            ->delete();

        GameInvite::query()->where('status', 'open')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('creator_id', $me->id)->where('invited_user_id', $target->id))
                ->orWhere(fn ($w) => $w->where('creator_id', $target->id)->where('invited_user_id', $me->id)))
            ->update(['status' => 'cancelled']);
    }
}
