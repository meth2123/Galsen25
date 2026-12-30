<?php

namespace App\Actions\Game;

use App\DTOs\Game\GameSession;
use App\DTOs\Game\Move;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\GameActionType;
use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameEngine;

class PlayMoveAction
{
    public function __construct(
        private GameEngine $engine,
        private GameActionRunner $runner,
    ) {}

    public function execute(Game $game, User $user, Move $move, int $expectedVersion): MoveResult
    {
        return $this->runner->run(
            $game, $user, GameActionType::MOVE, $move,
            fn (GameSession $s, PieceColor $color, int $now) => $this->engine->playMove($s, $color, $move, $expectedVersion, $now),
        );
    }
}
