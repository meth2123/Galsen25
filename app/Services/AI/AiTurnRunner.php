<?php

namespace App\Services\AI;

use App\Actions\Game\ClaimSurplaceAction;
use App\Actions\Game\EndChainAction;
use App\Actions\Game\PlayMoveAction;
use App\Enums\Game\AiDifficulty;
use App\Enums\Game\GameStatus;
use App\Models\Game;
use App\Services\Game\GameEngine;
use App\Services\Game\GameSessionMapper;

/**
 * Joue pour le robot tant que c'est à lui de jouer (enchaînement de captures, réclamation de surplace...).
 * Chaque action passe par les mêmes Actions que celles d'un joueur humain.
 */
class AiTurnRunner
{
    public function __construct(
        private GameEngine $engine,
        private GameSessionMapper $mapper,
        private AiPlayer $ai,
        private PlayMoveAction $play,
        private ClaimSurplaceAction $claim,
        private EndChainAction $endChain,
    ) {}

    public function run(Game $game): int
    {
        $played = 0;

        for ($i = 0; $i < 60; $i++) {
            $game = $game->fresh(['players.user']);

            if ($game === null || $game->ai_difficulty === null || $game->status === GameStatus::FINISHED) {
                break;
            }

            $bot = $game->players->first(fn ($p) => (bool) $p->user->is_bot);

            if ($bot === null || $bot->color !== $game->current_player_color) {
                break;
            }

            $session = $this->mapper->toSession($game);
            $action = $this->ai->chooseAction($this->engine, $session, AiDifficulty::from($game->ai_difficulty));
            $version = $session->state->version;

            $result = match ($action['type']) {
                'move' => $this->play->execute($game, $bot->user, $action['move'], $version),
                'claim' => $this->claim->execute($game, $bot->user, $action['piece_id'], $version),
                'end_chain' => $this->endChain->execute($game, $bot->user, $version),
            };

            if (! $result->accepted) {
                break; // ne jamais boucler sur une action refusée
            }

            $played++;
        }

        return $played;
    }
}
