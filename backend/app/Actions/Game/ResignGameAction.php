<?php

namespace App\Actions\Game;

use App\DTOs\Game\GameSession;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\GameActionType;
use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameEngine;

class ResignGameAction
{
    public function __construct(
        private GameEngine $engine,
        private GameActionRunner $runner,
    ) {}

    public function execute(Game $game, User $user): MoveResult
    {
        return $this->runner->run(
            $game, $user, GameActionType::RESIGN, null,
            function (GameSession $s, PieceColor $color, int $now) {
                $result = $this->engine->resign($s, $color, $now);

                return new MoveResult(
                    accepted: true,
                    gameResult: $result,
                    version: $s->state->version,
                    events: [[
                        'type' => 'game_finished',
                        'winner' => $result->winner?->value,
                        'reason' => $result->reason->value,
                    ]],
                );
            },
        );
    }
}
