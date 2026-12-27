<?php

namespace App\Console\Commands;

use App\Actions\Game\CheckTimeoutAction;
use App\Models\Game;
use App\Services\Game\GameClockService;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\ServerClock;
use Illuminate\Console\Command;

/** Termine les parties dont le temps est écoulé alors qu'aucun joueur n'a rien envoyé. */
class CheckGameTimeouts extends Command
{
    protected $signature = 'game:check-timeouts';

    protected $description = 'Constate les expirations de chronomètre (horloge serveur).';

    public function handle(GameSessionMapper $mapper, GameClockService $clock, CheckTimeoutAction $action): int
    {
        $now = ServerClock::nowMs();
        $finished = 0;

        Game::query()
            ->with('players.user')
            ->where('status', '!=', 'finished')
            ->where('time_control', '!=', 'unlimited')
            ->whereNotNull('clock_active_color')
            ->each(function (Game $game) use ($mapper, $clock, $action, $now, &$finished) {
                $session = $mapper->toSession($game);

                if (! $clock->hasExpired($session->clock, $now)) {
                    return;
                }

                $active = $session->clock->active;
                $player = $game->players->first(fn ($p) => $p->color === $active);

                $action->execute($game, $player->user);
                $finished++;
            });

        $this->info("Parties terminées pour temps écoulé : {$finished}");

        return self::SUCCESS;
    }
}
