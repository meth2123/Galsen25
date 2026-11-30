<?php

namespace App\Events\Game;

class GameFinished extends GameBroadcastEvent
{
    public function broadcastAs(): string
    {
        return 'game.finished';
    }
}
