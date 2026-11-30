<?php

namespace App\Actions\Game;

use App\DTOs\Game\GameResult;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\GameActionType;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameEngine;
use App\Services\Game\PresenceService;

/** Si l'adversaire est absent depuis trop longtemps, il perd la partie. Appelée à chaque signe de vie. */
class CheckAbandonmentAction
{
    public function __construct(
        private GameEngine $engine,
        private GameActionRunner $runner,
        private PresenceService $presence,
    ) {}

    public function execute(Game $game, User $viewer): ?GameResult
    {
        $absent = $this->presence->absentOpponentColor($game, $viewer);

        if ($absent === null) {
            return null;
        }

        $outcome = $this->runner->run(
            $game, $viewer, GameActionType::ABANDON, null,
            function (GameSession $s, PieceColor $color, int $now) use ($game, $absent): MoveResult {
                // Revérifié sous verrou : l'absent a peut-être reparu entre-temps.
                if ($s->state->status === GameStatus::FINISHED || ! $this->presence->isAbsent($game->id, $absent)) {
                    return new MoveResult(accepted: false, version: $s->state->version);
                }

                $result = $this->engine->abandon($s, $absent, $now);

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

        return $outcome->gameResult;
    }
}
