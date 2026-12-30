<?php

namespace App\Services\Tournament;

use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use App\Services\Game\BlockService;
use App\Services\Game\FriendService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permet de suivre en direct les parties de tournoi accessibles, les parties d'amis
 * et les parties des membres d'un même club (hors IA et sous réserve d'absence de blocage).
 */
class SpectateService
{
    public function __construct(
        private TournamentService $tournaments,
        private FriendService $friends,
        private BlockService $blocks,
    ) {}

    public function canSpectate(Game $game, ?User $user): bool
    {
        if ($game->ai_difficulty !== null) {
            return false;
        }

        $game->loadMissing('players.user');
        if ($game->players->contains(fn ($p) => $p->user && $p->user->is_bot)) {
            return false;
        }

        if ($game->tournament_id !== null) {
            $t = Tournament::query()->find($game->tournament_id);

            return $t !== null && $this->tournaments->canView($t, $user);
        }

        if ($user === null || $user->is_guest) {
            return false;
        }

        $playerUsers = $game->players->pluck('user')->filter();
        if ($playerUsers->contains(fn (User $p) => (int) $p->id === (int) $user->id)) {
            return true;
        }

        $allowed = false;
        $hasClubTable = Schema::hasTable('club_members');

        foreach ($playerUsers as $p) {
            if ($this->blocks->either($user, $p)) {
                return false;
            }
            if ($this->friends->areFriends($user, $p)) {
                $allowed = true;
            } elseif ($hasClubTable) {
                $sameClub = DB::table('club_members as a')
                    ->join('club_members as b', 'a.club_id', '=', 'b.club_id')
                    ->where('a.user_id', $user->id)
                    ->where('b.user_id', $p->id)
                    ->exists();
                if ($sameClub) {
                    $allowed = true;
                }
            }
        }

        return $allowed;
    }

    /** Renvoie l'ID de la partie en cours d'un joueur si le spectateur a le droit de la regarder. */
    public function activeGameIdForFriend(User $viewer, User $target): ?int
    {
        $game = Game::query()
            ->whereNull('ai_difficulty')
            ->where('status', '!=', 'finished')
            ->whereHas('players', fn ($q) => $q->where('user_id', $target->id))
            ->latest('id')
            ->first();

        if ($game !== null && $this->canSpectate($game, $viewer)) {
            return (int) $game->id;
        }

        return null;
    }

    /** Parties en cours (tournois, amis & clubs) que cet utilisateur peut suivre. */
    public function live(?User $user): array
    {
        $out = [];

        $games = Game::query()
            ->whereNull('ai_difficulty')
            ->where('status', '!=', 'finished')
            ->with('players.user:id,name,is_bot')
            ->latest('id')
            ->limit(50)
            ->get();

        foreach ($games as $g) {
            if (! $this->canSpectate($g, $user)) {
                continue;
            }

            $by = fn (string $c) => $g->players->first(fn ($p) => $p->color->value === $c)?->user?->name;
            $out[] = [
                'id' => $g->id,
                'tournament_id' => $g->tournament_id ? (int) $g->tournament_id : null,
                'tournament' => $g->tournament_id
                    ? Tournament::query()->whereKey($g->tournament_id)->value('name')
                    : 'Partie en direct',
                'is_friend' => $g->tournament_id === null,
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
