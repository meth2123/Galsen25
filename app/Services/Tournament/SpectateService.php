<?php

namespace App\Services\Tournament;

use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;

/**
 * Seules les parties de TOURNOI se suivent, et seulement si l'on a le droit de voir le tournoi
 * (ouvert à tous, ou créateur / inscrit / invité). Les autres parties restent privées.
 */
class SpectateService
{
    public function __construct(private TournamentService $tournaments) {}

    public function canSpectate(Game $game, ?User $user): bool
    {
        if ($game->tournament_id === null || $game->ai_difficulty !== null) {
            return false;
        }

        $t = Tournament::query()->find($game->tournament_id);

        return $t !== null && $this->tournaments->canView($t, $user);
    }

    /** Parties de tournoi en cours que cet utilisateur peut suivre. */
    public function live(?User $user): array
    {
        $out = [];

        $games = Game::query()
            ->whereNotNull('tournament_id')
            ->where('status', '!=', 'finished')
            ->with('players.user:id,name')
            ->latest('id')
            ->limit(40)
            ->get();

        foreach ($games as $g) {
            if (! $this->canSpectate($g, $user)) {
                continue;
            }

            $by = fn (string $c) => $g->players->first(fn ($p) => $p->color->value === $c)?->user?->name;
            $out[] = [
                'id' => $g->id,
                'tournament_id' => (int) $g->tournament_id,
                'tournament' => Tournament::query()->whereKey($g->tournament_id)->value('name'),
                'black' => $by('black'),
                'white' => $by('white'),
                'time_control' => $g->time_control->value,
            ];

            if (count($out) >= 12) {
                break;
            }
        }

        return $out;
    }
}
