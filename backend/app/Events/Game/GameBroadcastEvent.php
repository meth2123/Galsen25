<?php

namespace App\Events\Game;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Diffusé APRÈS validation de la transaction. Canal des joueurs (présence) + canal des spectateurs
 * (privé, accessible seulement pour les parties de tournoi que l'utilisateur a le droit de suivre).
 */
abstract class GameBroadcastEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $gameId,
        public array $payload,
    ) {}

    /** @return Channel[] */
    public function broadcastOn(): array
    {
        return [new PresenceChannel("game.{$this->gameId}"), new PrivateChannel("watch.{$this->gameId}")];
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
