<?php

namespace App\Events\Game;

class GameStarted extends GameBroadcastEvent
{
    public function broadcastAs(): string
    {
        return 'game.started';
    }
}
