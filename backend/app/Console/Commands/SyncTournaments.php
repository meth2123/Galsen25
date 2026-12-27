<?php

namespace App\Console\Commands;

use App\Models\Tournament;
use App\Services\Tournament\TournamentService;
use Illuminate\Console\Command;

/** Rattrape les matchs terminés non traités et ferme les tournois restés trop longtemps en inscription. */
class SyncTournaments extends Command
{
    protected $signature = 'tournaments:sync';

    protected $description = 'Met à jour les tournois en cours et annule ceux restés 7 jours en inscription.';

    public function handle(TournamentService $svc): int
    {
        Tournament::query()->where('status', 'running')->each(fn (Tournament $t) => $svc->sync($t));

        $stale = Tournament::query()
            ->where('status', 'registration')
            ->where('created_at', '<', now()->subDays(7))
            ->update(['status' => 'cancelled']);

        $this->info("Tournois annulés pour inactivité : {$stale}");

        return self::SUCCESS;
    }
}
