<?php

namespace App\Services\Game;

use App\Models\Friendship;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BadgeService
{
    public const DEFS = [
        'first_win' => ['Première victoire', 'Gagnez une partie.', '🏆'],
        'wins_10' => ['10 victoires', 'Gagnez 10 parties.', '🥉'],
        'wins_50' => ['50 victoires', 'Gagnez 50 parties.', '🥇'],
        'streak_5' => ['Invincible', 'Gagnez 5 parties d’affilée.', '🔥'],
        'chain_3' => ['Rafale', 'Enchaînez 3 prises avec le même pion.', '⚡'],
        'first_king' => ['Couronnée', 'Transformez un pion en dame.', '👑'],
        'surplace' => ['Œil de lynx', 'Réclamez un surplace.', '👁️'],
        'clean_win' => ['Sans faute', 'Gagnez sans subir de surplace.', '🛡️'],
        'beat_expert' => ['Maître de l’IA', 'Battez l’IA Expert.', '🤖'],
        'ranked_first' => ['Compétiteur', 'Terminez une partie classée.', '📈'],
        'tournament_win' => ['Champion', 'Gagnez un tournoi.', '🎖️'],
        'puzzles_10' => ['Tacticien', 'Réussissez 10 puzzles.', '🧩'],
        'daily_7' => ['Fidèle', 'Réussissez le défi du jour 7 jours de suite.', '📅'],
        'friends_5' => ['Sociable', 'Ayez 5 amis.', '🤝'],
        'league_gold' => ['Ligue Or', 'Atteignez la ligue Or.', '🌟'],
    ];

    /** Évalue, enregistre les nouveaux badges et renvoie la liste complète. */
    public function evaluate(User $u): array
    {
        $s = $this->stats($u);

        $rules = [
            'first_win' => [$s['wins'] >= 1, null],
            'wins_10' => [$s['wins'] >= 10, [$s['wins'], 10]],
            'wins_50' => [$s['wins'] >= 50, [$s['wins'], 50]],
            'streak_5' => [$s['best_streak'] >= 5, [$s['best_streak'], 5]],
            'chain_3' => [$s['max_chain'] >= 3, null],
            'first_king' => [$s['promoted'], null],
            'surplace' => [$s['claimed'], null],
            'clean_win' => [$s['clean_win'], null],
            'beat_expert' => [$s['beat_expert'], null],
            'ranked_first' => [$s['ranked'], null],
            'tournament_win' => [$s['tournament_win'], null],
            'puzzles_10' => [$s['puzzles'] >= 10, [$s['puzzles'], 10]],
            'daily_7' => [$s['daily_best'] >= 7, [$s['daily_best'], 7]],
            'friends_5' => [$s['friends'] >= 5, [$s['friends'], 5]],
            'league_gold' => [(int) $u->best_league_tier >= 3, null],
        ];

        $have = DB::table('user_badges')->where('user_id', $u->id)->pluck('earned_at', 'code');
        $new = [];

        foreach ($rules as $code => [$ok]) {
            if ($ok && ! $have->has($code)) {
                $at = now()->toDateTimeString();
                DB::table('user_badges')->insertOrIgnore(['user_id' => $u->id, 'code' => $code, 'earned_at' => $at]);
                $have->put($code, $at);
                $new[] = $code;
            }
        }

        $list = [];
        foreach (self::DEFS as $code => [$name, $desc, $icon]) {
            $prog = $rules[$code][1];
            $list[] = [
                'code' => $code, 'name' => $name, 'desc' => $desc, 'icon' => $icon,
                'earned' => $have->has($code),
                'earned_at' => $have->get($code),
                'progress' => $prog ? [min($prog[0], $prog[1]), $prog[1]] : null,
            ];
        }

        return ['badges' => $list, 'new' => $new, 'earned_count' => $have->count(), 'total' => count(self::DEFS)];
    }

    private function stats(User $u): array
    {
        $games = Game::query()->where('status', 'finished')
            ->whereHas('players', fn ($q) => $q->where('user_id', $u->id))
            ->with('players')->orderByDesc('id')->limit(300)->get()->sortBy('id')->values();

        $events = $games->isEmpty() ? collect() : GameEvent::query()
            ->whereIn('game_id', $games->pluck('id'))
            ->whereIn('event_type', ['move', 'capture', 'promotion', 'surplace_claimed'])
            ->orderBy('id')->get(['game_id', 'event_type', 'payload'])->groupBy('game_id');

        $o = ['wins' => 0, 'best_streak' => 0, 'max_chain' => 0, 'promoted' => false, 'claimed' => false,
            'clean_win' => false, 'beat_expert' => false, 'ranked' => false];
        $run = 0;

        foreach ($games as $g) {
            $me = $g->players->first(fn ($p) => (int) $p->user_id === (int) $u->id);
            if (! $me) {
                continue;
            }
            $col = $me->color->value;
            $letter = $col === 'black' ? 'B' : 'W';
            $won = $g->winner_id !== null && (int) $g->winner_id === (int) $u->id;

            if ($g->game_mode->value === 'ranked') {
                $o['ranked'] = true;
            }

            $chainRun = 0;
            $lastPiece = null;
            $suffered = false;

            foreach ($events->get($g->id, collect()) as $e) {
                $p = is_array($e->payload) ? $e->payload : (json_decode((string) $e->payload, true) ?: []);

                if ($e->event_type === 'capture') {
                    $pid = (string) ($p['piece_id'] ?? '');
                    $pid === $lastPiece ? $chainRun++ : [$chainRun = 1, $lastPiece = $pid];
                    if (substr($pid, 0, 1) === $letter) {
                        $o['max_chain'] = max($o['max_chain'], $chainRun);
                    }
                } elseif ($e->event_type === 'promotion') {
                    if (substr((string) ($p['piece_id'] ?? ''), 0, 1) === $letter) {
                        $o['promoted'] = true;
                    }
                } else {
                    $chainRun = 0;
                    $lastPiece = null;
                    if ($e->event_type === 'surplace_claimed') {
                        ($p['claimed_by'] ?? null) === $col ? $o['claimed'] = true : $suffered = true;
                    }
                }
            }

            if ($won) {
                $o['wins']++;
                $run++;
                $o['best_streak'] = max($o['best_streak'], $run);
                if (! $suffered) {
                    $o['clean_win'] = true;
                }
                if ($g->ai_difficulty === 'expert') {
                    $o['beat_expert'] = true;
                }
            } else {
                $run = 0;
            }
        }

        $o['tournament_win'] = Tournament::query()->where('winner_id', $u->id)->where('status', 'finished')->exists();
        $o['friends'] = Friendship::query()->where('status', 'accepted')
            ->where(fn ($q) => $q->where('requester_id', $u->id)->orWhere('receiver_id', $u->id))->count();
        $o['puzzles'] = Schema::hasTable('puzzle_solves') ? DB::table('puzzle_solves')->where('user_id', $u->id)->count() : 0;
        $o['daily_best'] = $this->bestDailyRun($u);

        return $o;
    }

    private function bestDailyRun(User $u): int
    {
        if (! Schema::hasTable('daily_solves')) {
            return 0;
        }

        $days = DB::table('daily_solves')->where('user_id', $u->id)->pluck('day')
            ->map(fn ($d) => strtotime(substr((string) $d, 0, 10)))->sort()->values();

        $best = 0;
        $run = 0;
        $prev = null;

        foreach ($days as $t) {
            $run = ($prev !== null && $t - $prev === 86400) ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $t;
        }

        return $best;
    }
}
