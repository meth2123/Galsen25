<?php

namespace App\Actions\Game;

use App\DTOs\Game\GameSession;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\GameActionType;
use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameEngine;

class ClaimSurplaceAction
{
    public function __construct(
        private GameEngine $engine,
        private GameActionRunner $runner,
    ) {}

    public function execute(Game $game, User $user, string $pieceId, int $expectedVersion): MoveResult
    {
        return $this->runner->run(
            $game, $user, GameActionType::SURPLACE, null,
            fn (GameSession $s, PieceColor $color, int $now) => $this->engine->claimSurplace($s, $color, $pieceId, $expectedVersion, $now),
        );
    }
}
