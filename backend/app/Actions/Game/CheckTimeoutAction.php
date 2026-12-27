<?php

namespace App\Actions\Game;

use App\DTOs\Game\GameSession;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\GameActionType;
use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameEngine;

/** Constate une expiration du temps sans qu'aucune action de jeu n'ait eu lieu. */
class CheckTimeoutAction
{
    public function __construct(
        private GameEngine $engine,
        private GameActionRunner $runner,
    ) {}

    public function execute(Game $game, User $user): MoveResult
    {
        return $this->runner->run(
            $game, $user, GameActionType::TIMEOUT, null,
            function (GameSession $s, PieceColor $color, int $now) {
                $result = $this->engine->checkTimeout($s, $now);

                return new MoveResult(accepted: false, gameResult: $result, version: $s->state->version);
            },
        );
    }
}
