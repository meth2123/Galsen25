<?php

namespace App\Events\Game;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Signal minimal ("le tournoi a changé") : le client recharge via l'API, qui applique les droits d'accès. */
class TournamentUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $tournamentId, public array $payload = []) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("tournament.{$this->tournamentId}")];
    }

    public function broadcastAs(): string
    {
        return 'tournament.updated';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
