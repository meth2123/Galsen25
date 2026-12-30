<?php

namespace App\Events\Game;

class MovePlayed extends GameBroadcastEvent
{
    public function broadcastAs(): string
    {
        return 'move.played';
    }
}
