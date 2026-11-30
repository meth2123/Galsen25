<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\Enums\Game\PieceColor;

class TurnService
{
    public function switchTurn(GameState $state): void
    {
        $state->currentPlayer = $state->currentPlayer->opponent();
    }

    public function isPlayersTurn(GameState $state, PieceColor $player): bool
    {
        return $state->currentPlayer === $player;
    }
}
