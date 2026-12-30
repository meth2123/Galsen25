<?php

namespace App\Actions\Game;

use App\DTOs\Game\GameSession;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\GameActionType;
use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameEngine;

class EndChainAction
{
    public function __construct(
        private GameEngine $engine,
        private GameActionRunner $runner,
    ) {}

    public function execute(Game $game, User $user, int $expectedVersion): MoveResult
    {
        return $this->runner->run(
            $game, $user, GameActionType::END_CHAIN, null,
            fn (GameSession $s, PieceColor $color, int $now) => $this->engine->endChain($s, $color, $expectedVersion, $now),
        );
    }
}
