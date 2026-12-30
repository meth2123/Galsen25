<?php

namespace App\Events\Game;

class SurplaceClaimed extends GameBroadcastEvent
{
    public function broadcastAs(): string
    {
        return 'surplace.claimed';
    }
}
