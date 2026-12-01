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
    public const CATEGORIES = [
        'victoires'   => 'Victoires & Séries',
        'tactique'    => 'Tactique & Damier',
        'puzzles'     => 'Puzzles & Défis',
        'competition' => 'Compétition & Social',
    ];

    /**
     * Format : [Nom, Description, Catégorie, Icône Game-icons.net, Fond tuile, Couleur icône, Pastille]
     */
    public const DEFS = [
        // --- VICTOIRES & SÉRIES ---
        'first_win'      => ['Première victoire', 'Gagnez votre première partie.', 'victoires', 'trophy-cup', '#E5B80B', '#1F1A00', '1'],
        'wins_10'        => ['10 victoires', 'Gagnez 10 parties.', 'victoires', 'medal', '#CD7F32', '#FFFFFF', '10'],
        'wins_50'        => ['50 victoires', 'Gagnez 50 parties.', 'victoires', 'laurel-crown', '#BDC3C7', '#1C2833', '50'],
        'wins_100'       => ['Centurion', 'Gagnez 100 parties.', 'victoires', 'laurels-trophy', '#F1C40F', '#1F1A00', '100'],
        'streak_5'       => ['Invincible', 'Gagnez 5 parties d’affilée.', 'victoires', 'flame', '#E05A47', '#FFFFFF', '5'],
        'streak_10'      => ['Inarrêtable', 'Gagnez 10 parties d’affilée.', 'victoires', 'dragon-head', '#C0392B', '#FFFFFF', '10'],

        // --- TACTIQUE & RÈGLES DU DAMIER (GALSEN 25) ---
        'chain_3'        => ['Rafale', 'Enchaînez 3 prises avec le même pion.', 'tactique', 'lightning-trio', '#F39C12', '#1F1A00', 'x3'],
        'chain_4'        => ['Foudre du Damier', 'Enchaînez 4 prises ou plus en un seul tour.', 'tactique', 'thor-hammer', '#8E44AD', '#FFFFFF', 'x4'],
        'first_king'     => ['Couronnée', 'Transformez un pion en dame.', 'tactique', 'queen-crown', '#D4AF37', '#1F1A00', null],
        'double_queen'   => ['Double Couronne', 'Promouvez 2 dames dans une même partie.', 'tactique', 'tiara', '#E05A47', '#FFFFFF', 'x2'],
        'queen_slayer'   => ['Dame Assassine', 'Capturez 5 pièces avec un même pion dans une partie.', 'tactique', 'crossed-swords', '#D9534F', '#1A1A1A', '5'],
        'surplace'       => ['Œil de lynx', 'Réclamez un surplace.', 'tactique', 'eagle-emblem', '#2980B9', '#FFFFFF', null],
        'surplace_10'    => ['Arbitre Implacable', 'Réclamez 10 surplaces au total.', 'tactique', 'magnifying-glass', '#16A085', '#FFFFFF', '10'],
        'clean_win'      => ['Sans faute', 'Gagnez sans subir de surplace.', 'tactique', 'checked-shield', '#27AE60', '#FFFFFF', null],
        'survivor_draw'  => ['Forteresse', 'Arrachez 5 matchs nuls.', 'tactique', 'castle', '#5D6D7E', '#FFFFFF', '5'],

        // --- PUZZLES & DÉFIS ---
        'puzzles_10'     => ['Tacticien', 'Réussissez 10 puzzles.', 'puzzles', 'jigsaw-piece', '#DCDCDC', '#E67E22', '10'],
        'puzzles_25'     => ['Problème 25', 'Réussissez 25 puzzles.', 'puzzles', 'brain', '#DCDCDC', '#E05A47', '25'],
        'puzzles_100'    => ['Grand Stratège', 'Réussissez 100 puzzles.', 'puzzles', 'chess-knight', '#F1C40F', '#1F1A00', '100'],
        'daily_3'        => ['Régulier', 'Réussissez le défi du jour 3 jours de suite.', 'puzzles', 'sun', '#E67E22', '#FFFFFF', '3'],
        'daily_7'        => ['Fidèle', 'Réussissez le défi du jour 7 jours de suite.', 'puzzles', 'calendar', '#3498DB', '#FFFFFF', '7'],

        // --- COMPÉTITION, IA & SOCIAL ---
        'beat_expert'    => ['Maître de l’IA', 'Battez l’IA Expert.', 'competition', 'artificial-intelligence', '#3F51B5', '#FFFFFF', null],
        'ranked_first'   => ['Compétiteur', 'Terminez une partie classée.', 'competition', 'podium', '#2ECC71', '#0D241B', null],
        'tournament_win' => ['Champion', 'Gagnez un tournoi.', 'competition', 'ribbon-medal', '#F1C40F', '#1F1A00', null],
        'league_gold'    => ['Ligue Or', 'Atteignez la ligue Or.', 'competition', 'star-medal', '#D4AF37', '#1F1A00', null],
        'friends_5'      => ['Sociable', 'Ayez 5 amis.', 'competition', 'shaking-hands', '#1ABC9C', '#0D241B', '5'],
    ];

    /** Évalue, enregistre les nouveaux badges et renvoie la liste complète. */
    public function evaluate(User $u): array
    {
        $s = $this->stats($u);

        $rules = [
            'first_win'      => [$s['wins'] >= 1, null],
            'wins_10'        => [$s['wins'] >= 10, [$s['wins'], 10]],
            'wins_50'        => [$s['wins'] >= 50, [$s['wins'], 50]],
            'wins_100'       => [$s['wins'] >= 100, [$s['wins'], 100]],
            'streak_5'       => [$s['best_streak'] >= 5, [$s['best_streak'], 5]],
            'streak_10'      => [$s['best_streak'] >= 10, [$s['best_streak'], 10]],
            'chain_3'        => [$s['max_chain'] >= 3, null],
            'chain_4'        => [$s['max_chain'] >= 4, null],
            'first_king'     => [$s['promoted'], null],
            'double_queen'   => [$s['max_game_promotions'] >= 2, [$s['max_game_promotions'], 2]],
            'queen_slayer'   => [$s['max_piece_captures'] >= 5, [$s['max_piece_captures'], 5]],
            'surplace'       => [$s['surplaces_claimed'] >= 1, null],
            'surplace_10'    => [$s['surplaces_claimed'] >= 10, [$s['surplaces_claimed'], 10]],
            'clean_win'      => [$s['clean_win'], null],
            'survivor_draw'  => [$s['draws'] >= 5, [$s['draws'], 5]],
            'puzzles_10'     => [$s['puzzles'] >= 10, [$s['puzzles'], 10]],
            'puzzles_25'     => [$s['puzzles'] >= 25, [$s['puzzles'], 25]],
            'puzzles_100'    => [$s['puzzles'] >= 100, [$s['puzzles'], 100]],
            'daily_3'        => [$s['daily_best'] >= 3, [$s['daily_best'], 3]],
            'daily_7'        => [$s['daily_best'] >= 7, [$s['daily_best'], 7]],
            'beat_expert'    => [$s['beat_expert'], null],
            'ranked_first'   => [$s['ranked'], null],
            'tournament_win' => [$s['tournament_win'], null],
            'league_gold'    => [(int) $u->best_league_tier >= 3, null],
            'friends_5'      => [$s['friends'] >= 5, [$s['friends'], 5]],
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
        foreach (self::DEFS as $code => [$name, $desc, $cat, $icon, $bg, $fg, $pill]) {
            $prog = $rules[$code][1];
            $list[] = [
                'code'      => $code,
                'name'      => $name,
                'desc'      => $desc,
                'category'  => $cat,
                'icon'      => $icon,
                'bg'        => $bg,
                'fg'        => $fg,
                'pill'      => $pill,
                'earned'    => $have->has($code),
                'earned_at' => $have->get($code),
                'progress'  => $prog ? [min($prog[0], $prog[1]), $prog[1]] : null,
            ];
        }

        return [
            'badges'       => $list,
            'categories'   => self::CATEGORIES,
            'new'          => $new,
            'earned_count' => $have->count(),
            'total'        => count(self::DEFS),
        ];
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

        $o = [
            'wins'                => 0,
            'draws'               => 0,
            'best_streak'         => 0,
            'max_chain'           => 0,
            'max_piece_captures'  => 0,
            'max_game_promotions' => 0,
            'promoted'            => false,
            'surplaces_claimed'   => 0,
            'clean_win'           => false,
            'beat_expert'         => false,
            'ranked'              => false,
        ];
        $run = 0;

        foreach ($games as $g) {
            $me = $g->players->first(fn ($p) => (int) $p->user_id === (int) $u->id);
            if (! $me) {
                continue;
            }
            $col = $me->color->value;
            $letter = $col === 'black' ? 'B' : 'W';
            $isDraw = $g->winner_id === null;
            $won = ! $isDraw && (int) $g->winner_id === (int) $u->id;

            if ($g->game_mode->value === 'ranked') {
                $o['ranked'] = true;
            }

            $chainRun = 0;
            $lastPiece = null;
            $suffered = false;
            $gamePromotions = 0;
            $pieceCaptures = [];

            foreach ($events->get($g->id, collect()) as $e) {
                $p = is_array($e->payload) ? $e->payload : (json_decode((string) $e->payload, true) ?: []);

                if ($e->event_type === 'capture') {
                    $pid = (string) ($p['piece_id'] ?? '');
                    $pid === $lastPiece ? $chainRun++ : [$chainRun = 1, $lastPiece = $pid];

                    if (substr($pid, 0, 1) === $letter) {
                        $o['max_chain'] = max($o['max_chain'], $chainRun);
                        $pieceCaptures[$pid] = ($pieceCaptures[$pid] ?? 0) + 1;
                        $o['max_piece_captures'] = max($o['max_piece_captures'], $pieceCaptures[$pid]);
                    }
                } elseif ($e->event_type === 'promotion') {
                    if (substr((string) ($p['piece_id'] ?? ''), 0, 1) === $letter) {
                        $o['promoted'] = true;
                        $gamePromotions++;
                        $o['max_game_promotions'] = max($o['max_game_promotions'], $gamePromotions);
                    }
                } else {
                    $chainRun = 0;
                    $lastPiece = null;
                    if ($e->event_type === 'surplace_claimed') {
                        if (($p['claimed_by'] ?? null) === $col) {
                            $o['surplaces_claimed']++;
                        } else {
                            $suffered = true;
                        }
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
            } elseif ($isDraw) {
                $o['draws']++;
                $run = 0;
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
