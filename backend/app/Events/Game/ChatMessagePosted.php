<?php

namespace App\Events\Game;

use Illuminate\Broadcasting\PresenceChannel;

/** Le chat n'est JAMAIS envoyé aux spectateurs. */
class ChatMessagePosted extends GameBroadcastEvent
{
    public function broadcastOn(): array
    {
        return [new PresenceChannel("game.{$this->gameId}")];
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }
}
