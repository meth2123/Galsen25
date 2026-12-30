<?php

namespace App\Actions\Game;

use App\Enums\Game\GameMode;
use App\Models\Game;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\RatingService;
use App\Services\Tournament\TournamentService;
use Illuminate\Support\Facades\DB;
use Throwable;

class FinishGameAction
{
    public function __construct(
        private RatingService $ratings,
        private GameSessionMapper $mapper,
    ) {}

    /**
     * Le résultat, le gagnant et l'arrêt des chronomètres sont déjà écrits par le mapper.
     * Ici : horodatage de fin, mise à jour du tournoi éventuel, puis classement UNIQUEMENT si la partie est classée.
     * Idempotent : un deuxième appel ne change rien.
     */
    public function execute(Game $game): void
    {
        if ($game->finished_at === null) {
            $game->finished_at = now();
            $game->save();
        }

        $this->notifyTournament($game);

        if ($game->game_mode !== GameMode::RANKED) {
            return;
        }

        $result = $this->mapper->toSession($game->fresh('players'))->result;

        if ($result !== null) {
            $this->ratings->updateRankings($game, $result);
        }
    }

    private function notifyTournament(Game $game): void
    {
        if ($game->tournament_match_id === null) {
            return;
        }

        try {
            DB::transaction(fn () => app(TournamentService::class)->onGameFinished($game));
        } catch (Throwable $e) {
            report($e); // le rattrapage (tournaments:sync) reprendra ce match
        }
    }
}
