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
        'victoires'   => 'Victoires & Combats',
        'series'      => 'Séries & Invincibilité',
        'tactique'    => 'Tactique & Surplace',
        'dames'       => 'Dames & Couronnements',
        'puzzles'     => 'Puzzles & Défis',
        'competition' => 'Compétition, IA & Social',
    ];

    /**
     * Format : [Nom, Description, Catégorie, Icône Game-icons.net, Fond tuile, Couleur icône, Pastille]
     */
    public const DEFS = [
        // --- 1. VICTOIRES & COMBATS (14) ---
        'first_win'     => ['Première victoire', 'Gagnez votre première partie en ligne.', 'victoires', 'trophy-cup', '#E5B80B', '#1F1A00', '1'],
        'wins_5'        => ['Apprenti vainqueur', 'Gagnez 5 parties en ligne.', 'victoires', 'broadsword', '#A3B899', '#102418', '5'],
        'wins_10'       => ['10 victoires', 'Gagnez 10 parties en ligne.', 'victoires', 'medal', '#CD7F32', '#FFFFFF', '10'],
        'wins_25'       => ['Vétéran du damier', 'Gagnez 25 parties en ligne.', 'victoires', 'shield', '#5DADE2', '#0B2239', '25'],
        'wins_50'       => ['50 victoires', 'Gagnez 50 parties en ligne.', 'victoires', 'laurel-crown', '#BDC3C7', '#1C2833', '50'],
        'wins_100'      => ['Centurion', 'Gagnez 100 parties en ligne.', 'victoires', 'laurels-trophy', '#F1C40F', '#1F1A00', '100'],
        'wins_250'      => ['Légende vivante', 'Gagnez 250 parties en ligne.', 'victoires', 'throne-king', '#9B59B6', '#FFFFFF', '250'],
        'games_10'      => ['Échauffement', 'Terminez 10 parties en ligne.', 'victoires', 'chess-pawn', '#52BE80', '#0D241B', '10'],
        'games_50'      => ['Habitué de l’arène', 'Terminez 50 parties en ligne.', 'victoires', 'compass', '#48C9B0', '#0B2E27', '50'],
        'games_150'     => ['Marathonien', 'Terminez 150 parties en ligne.', 'victoires', 'hourglass', '#E67E22', '#FFFFFF', '150'],
        'games_300'     => ['Pilier de Galsen', 'Terminez 300 parties en ligne.', 'victoires', 'tower-flag', '#D4AF37', '#1F1A00', '300'],
        'captures_25'   => ['Chasseur', 'Capturez 25 pièces adverses en ligne.', 'victoires', 'archery-target', '#E74C3C', '#FFFFFF', '25'],
        'captures_150'  => ['Prédateur', 'Capturez 150 pièces adverses en ligne.', 'victoires', 'wolf-head', '#C0392B', '#FFFFFF', '150'],
        'captures_500'  => ['Moissonneur', 'Capturez 500 pièces adverses en ligne.', 'victoires', 'battle-axe', '#922B21', '#F9E79F', '500'],

        // --- 2. SÉRIES & INVINCIBILITÉ (10) ---
        'streak_3'      => ['Lancé', 'Gagnez 3 parties en ligne d’affilée.', 'series', 'fireball', '#F39C12', '#1F1A00', '3'],
        'streak_5'      => ['Invincible', 'Gagnez 5 parties en ligne d’affilée.', 'series', 'flame', '#E05A47', '#FFFFFF', '5'],
        'streak_7'      => ['Main chaude', 'Gagnez 7 parties en ligne d’affilée.', 'series', 'fire-ring', '#D35400', '#FFFFFF', '7'],
        'streak_10'     => ['Inarrêtable', 'Gagnez 10 parties en ligne d’affilée.', 'series', 'dragon-head', '#C0392B', '#FFFFFF', '10'],
        'streak_15'     => ['Domination totale', 'Gagnez 15 parties en ligne d’affilée.', 'series', 'lion', '#F1C40F', '#1F1A00', '15'],
        'unbeaten_8'    => ['Muraille', 'Enchaînez 8 parties en ligne sans défaite.', 'series', 'spartan-helmet', '#5499C7', '#FFFFFF', '8'],
        'unbeaten_15'   => ['Bastion imprenable', 'Enchaînez 15 parties en ligne sans défaite.', 'series', 'knight-helmet', '#2E86C1', '#FFFFFF', '15'],
        'clean_win'     => ['Sans faute', 'Gagnez en ligne sans subir de surplace.', 'series', 'checked-shield', '#27AE60', '#FFFFFF', null],
        'clean_wins_10' => ['Discipline de fer', 'Gagnez 10 parties en ligne sans surplace.', 'series', 'laurels', '#1E8449', '#FFFFFF', '10'],
        'clean_wins_30' => ['Perfectionniste', 'Gagnez 30 parties en ligne sans surplace.', 'series', 'diamond-hard', '#58D68D', '#0B2E1B', '30'],

        // --- 3. TACTIQUE & SURPLACE (16) ---
        'chain_2'         => ['Double frappe', 'Réalisez une double prise en ligne.', 'tactique', 'lightning-bolt', '#F4D03F', '#1F1A00', 'x2'],
        'chain_3'         => ['Rafale', 'Enchaînez 3 prises en ligne avec le même pion.', 'tactique', 'lightning-trio', '#F39C12', '#1F1A00', 'x3'],
        'chain_4'         => ['Foudre du Damier', 'Enchaînez 4 prises ou plus en ligne.', 'tactique', 'thor-hammer', '#8E44AD', '#FFFFFF', 'x4'],
        'chain_5'         => ['Cataclysme', 'Enchaînez 5 prises ou plus en ligne.', 'tactique', 'tornado', '#6C3483', '#F9E79F', 'x5'],
        'chains_3_5'      => ['Combinateur', 'Réalisez 5 rafales de 3 prises en ligne.', 'tactique', 'gears', '#EB984E', '#1F1A00', '5'],
        'chains_3_20'     => ['Maître des rafales', 'Réalisez 20 rafales de 3 prises en ligne.', 'tactique', 'lightning-storm', '#AF7AC5', '#1A0B24', '20'],
        'surplace'        => ['Œil de lynx', 'Réclamez votre premier surplace en ligne.', 'tactique', 'eagle-emblem', '#2980B9', '#FFFFFF', null],
        'surplace_5'      => ['Vigilant', 'Réclamez 5 surplaces en ligne.', 'tactique', 'spyglass', '#1F618D', '#FFFFFF', '5'],
        'surplace_10'     => ['Arbitre Implacable', 'Réclamez 10 surplaces en ligne.', 'tactique', 'magnifying-glass', '#16A085', '#FFFFFF', '10'],
        'surplace_25'     => ['Inquisiteur', 'Réclamez 25 surplaces en ligne.', 'tactique', 'owl', '#117864', '#FFFFFF', '25'],
        'double_surplace' => ['Double sanction', 'Réclamez 2 surplaces dans une même partie.', 'tactique', 'cobra', '#E67E22', '#1F1A00', 'x2'],
        'survivor_draw'   => ['Forteresse', 'Arrachez 5 matchs nuls en ligne.', 'tactique', 'castle', '#5D6D7E', '#FFFFFF', '5'],
        'draws_15'        => ['Pacificateur', 'Arrachez 15 matchs nuls en ligne.', 'tactique', 'sands-of-time', '#85929E', '#141A21', '15'],
        'blitz_win'       => ['Victoire éclair', 'Gagnez en ligne en 14 coups ou moins.', 'tactique', 'stopwatch', '#F5B041', '#1F1A00', '≤14'],
        'crushing_win'    => ['Écrasement', 'Gagnez en ligne avec au moins 6 pièces.', 'tactique', 'fist', '#DC7633', '#FFFFFF', '6+'],
        'comeback_win'    => ['Dernier souffle', 'Gagnez en ligne après être tombé à 1 pièce.', 'tactique', 'trident', '#EC7063', '#1F0907', '1'],

        // --- 4. DAMES & COURONNEMENTS (12) ---
        'first_king'    => ['Couronnée', 'Transformez un pion en dame en ligne.', 'dames', 'queen-crown', '#D4AF37', '#1F1A00', null],
        'kings_10'      => ['Dynastie', 'Promouvez 10 dames au total en ligne.', 'dames', 'crown', '#F1C40F', '#1F1A00', '10'],
        'kings_50'      => ['Souveraineté', 'Promouvez 50 dames au total en ligne.', 'dames', 'chess-queen', '#E5B80B', '#1F1A00', '50'],
        'kings_150'     => ['Empire royal', 'Promouvez 150 dames au total en ligne.', 'dames', 'chess-king', '#F9E79F', '#2C2200', '150'],
        'double_queen'  => ['Double Couronne', 'Promouvez 2 dames dans une partie en ligne.', 'dames', 'tiara', '#E05A47', '#FFFFFF', 'x2'],
        'triple_queen'  => ['Cour royale', 'Promouvez 3 dames dans une partie en ligne.', 'dames', 'stars-stack', '#C0392B', '#F9E79F', 'x3'],
        'queen_slayer'  => ['Dame Assassine', 'Capturez 5 pièces avec une même pièce en ligne.', 'dames', 'crossed-swords', '#D9534F', '#1A1A1A', '5'],
        'queen_rampage' => ['Furie Royale', 'Capturez 7 pièces avec une même pièce en ligne.', 'dames', 'muscle-up', '#922B21', '#FFFFFF', '7'],
        'early_crown'   => ['Percée rapide', 'Promouvez une dame dès vos 6 premiers coups.', 'dames', 'checkered-flag', '#58D68D', '#0D241B', '≤6'],
        'royal_finish'  => ['Finition impériale', 'Gagnez en ligne avec au moins 2 dames.', 'dames', 'gem-pendant', '#AF7AC5', '#FFFFFF', '2+'],
        'no_queen_win'  => ['Victoire terrestre', 'Gagnez en ligne sans promouvoir de pion.', 'dames', 'chess-rook', '#7FB3D5', '#0D2235', null],
        'king_hunter'   => ['Régicide', 'Capturez 10 dames adverses en ligne.', 'dames', 'key', '#F39C12', '#1F1A00', '10'],

        // --- 5. PUZZLES & DÉFIS (14) ---
        'puzzles_1'   => ['Premier déclic', 'Résolvez votre premier puzzle.', 'puzzles', 'light-bulb', '#F7DC6F', '#1F1A00', '1'],
        'puzzles_10'  => ['Tacticien', 'Réussissez 10 puzzles.', 'puzzles', 'jigsaw-piece', '#DCDCDC', '#E67E22', '10'],
        'puzzles_25'  => ['Problème 25', 'Réussissez 25 puzzles.', 'puzzles', 'brain', '#DCDCDC', '#E05A47', '25'],
        'puzzles_50'  => ['Esprit vif', 'Réussissez 50 puzzles.', 'puzzles', 'spell-book', '#5DADE2', '#0B2239', '50'],
        'puzzles_100' => ['Grand Stratège', 'Réussissez 100 puzzles.', 'puzzles', 'chess-knight', '#F1C40F', '#1F1A00', '100'],
        'puzzles_200' => ['Virtuose', 'Réussissez 200 puzzles.', 'puzzles', 'crystal-ball', '#8E44AD', '#FFFFFF', '200'],
        'puzzles_300' => ['Maître des défis', 'Réussissez 300 puzzles.', 'puzzles', 'star-formation', '#F1C40F', '#1F1A00', '300'],
        'tactics_5'   => ['Calculateur', 'Résolvez 5 scénarios tactiques.', 'puzzles', 'scroll-unfurled', '#48C9B0', '#0B2E27', '5'],
        'tactics_25'  => ['Vision profonde', 'Résolvez 25 scénarios tactiques.', 'puzzles', 'treasure-map', '#16A085', '#FFFFFF', '25'],
        'tactics_75'  => ['Grand Maître tactique', 'Résolvez 75 scénarios tactiques.', 'puzzles', 'bullseye', '#117864', '#F9E79F', '75'],
        'daily_1'     => ['Défi relevé', 'Réussissez un défi du jour.', 'puzzles', 'rising-sun', '#F5B041', '#1F1A00', '1'],
        'daily_3'     => ['Régulier', 'Réussissez le défi du jour 3 jours de suite.', 'puzzles', 'sun', '#E67E22', '#FFFFFF', '3'],
        'daily_7'     => ['Fidèle', 'Réussissez le défi du jour 7 jours de suite.', 'puzzles', 'calendar', '#3498DB', '#FFFFFF', '7'],
        'daily_21'    => ['Rituel quotidien', 'Réussissez le défi du jour 21 jours de suite.', 'puzzles', 'moon', '#2874A6', '#F9E79F', '21'],

        // --- 6. COMPÉTITION, IA & SOCIAL (14) ---
        'beat_easy'      => ['Premiers pas IA', 'Battez l’IA Facile.', 'competition', 'chess-bishop', '#52BE80', '#0D241B', null],
        'beat_medium'    => ['Contre-attaque IA', 'Battez l’IA Moyen.', 'competition', 'shield-reflect', '#2E86C1', '#FFFFFF', null],
        'beat_hard'      => ['Tête froide', 'Battez l’IA Difficile.', 'competition', 'spartan-helmet', '#8E44AD', '#FFFFFF', null],
        'beat_expert'    => ['Maître de l’IA', 'Battez l’IA Expert.', 'competition', 'artificial-intelligence', '#3F51B5', '#FFFFFF', null],
        'expert_5'       => ['Dompteur d’algorithme', 'Battez l’IA Expert 5 fois.', 'competition', 'world', '#1A237E', '#F9E79F', '5'],
        'ranked_first'   => ['Compétiteur', 'Terminez une partie classée.', 'competition', 'podium', '#2ECC71', '#0D241B', null],
        'ranked_10'      => ['Chasseur d’Elo', 'Gagnez 10 parties classées.', 'competition', 'rank-2', '#27AE60', '#FFFFFF', '10'],
        'ranked_30'      => ['Élite classée', 'Gagnez 30 parties classées.', 'competition', 'rank-1', '#F1C40F', '#1F1A00', '30'],
        'league_silver'  => ['Ligue Argent', 'Atteignez la ligue Argent.', 'competition', 'medal', '#BDC3C7', '#1C2833', null],
        'league_gold'    => ['Ligue Or', 'Atteignez la ligue Or.', 'competition', 'star-medal', '#D4AF37', '#1F1A00', null],
        'league_diamond' => ['Ligue Diamant', 'Atteignez la ligue Diamant ou supérieure.', 'competition', 'diamond-hard', '#5DADE2', '#0B2239', null],
        'tournament_win' => ['Champion', 'Gagnez un tournoi.', 'competition', 'ribbon-medal', '#F1C40F', '#1F1A00', null],
        'friends_1'      => ['Premier partenaire', 'Ajoutez votre premier ami.', 'competition', 'high-five', '#48C9B0', '#0B2E27', '1'],
        'friends_5'      => ['Sociable', 'Ayez 5 amis.', 'competition', 'shaking-hands', '#1ABC9C', '#0D241B', '5'],
    ];

    /** Évalue, enregistre les nouveaux badges et renvoie la liste complète (80 succès). */
    public function evaluate(User $u): array
    {
        $s = $this->stats($u);
        $tier = (int) $u->best_league_tier;

        $rules = [
            // 1. Victoires & Combats (parties publiques/tournois uniquement)
            'first_win'     => [$s['wins'] >= 1, null],
            'wins_5'        => [$s['wins'] >= 5, [$s['wins'], 5]],
            'wins_10'       => [$s['wins'] >= 10, [$s['wins'], 10]],
            'wins_25'       => [$s['wins'] >= 25, [$s['wins'], 25]],
            'wins_50'       => [$s['wins'] >= 50, [$s['wins'], 50]],
            'wins_100'      => [$s['wins'] >= 100, [$s['wins'], 100]],
            'wins_250'      => [$s['wins'] >= 250, [$s['wins'], 250]],
            'games_10'      => [$s['games'] >= 10, [$s['games'], 10]],
            'games_50'      => [$s['games'] >= 50, [$s['games'], 50]],
            'games_150'     => [$s['games'] >= 150, [$s['games'], 150]],
            'games_300'     => [$s['games'] >= 300, [$s['games'], 300]],
            'captures_25'   => [$s['total_captures'] >= 25, [$s['total_captures'], 25]],
            'captures_150'  => [$s['total_captures'] >= 150, [$s['total_captures'], 150]],
            'captures_500'  => [$s['total_captures'] >= 500, [$s['total_captures'], 500]],

            // 2. Séries & Invincibilité
            'streak_3'      => [$s['best_streak'] >= 3, [$s['best_streak'], 3]],
            'streak_5'      => [$s['best_streak'] >= 5, [$s['best_streak'], 5]],
            'streak_7'      => [$s['best_streak'] >= 7, [$s['best_streak'], 7]],
            'streak_10'     => [$s['best_streak'] >= 10, [$s['best_streak'], 10]],
            'streak_15'     => [$s['best_streak'] >= 15, [$s['best_streak'], 15]],
            'unbeaten_8'    => [$s['best_unbeaten'] >= 8, [$s['best_unbeaten'], 8]],
            'unbeaten_15'   => [$s['best_unbeaten'] >= 15, [$s['best_unbeaten'], 15]],
            'clean_win'     => [$s['clean_wins'] >= 1, null],
            'clean_wins_10' => [$s['clean_wins'] >= 10, [$s['clean_wins'], 10]],
            'clean_wins_30' => [$s['clean_wins'] >= 30, [$s['clean_wins'], 30]],

            // 3. Tactique & Surplace
            'chain_2'         => [$s['max_chain'] >= 2, null],
            'chain_3'         => [$s['max_chain'] >= 3, null],
            'chain_4'         => [$s['max_chain'] >= 4, null],
            'chain_5'         => [$s['max_chain'] >= 5, null],
            'chains_3_5'      => [$s['chains_3_plus'] >= 5, [$s['chains_3_plus'], 5]],
            'chains_3_20'     => [$s['chains_3_plus'] >= 20, [$s['chains_3_plus'], 20]],
            'surplace'        => [$s['surplaces_claimed'] >= 1, null],
            'surplace_5'      => [$s['surplaces_claimed'] >= 5, [$s['surplaces_claimed'], 5]],
            'surplace_10'     => [$s['surplaces_claimed'] >= 10, [$s['surplaces_claimed'], 10]],
            'surplace_25'     => [$s['surplaces_claimed'] >= 25, [$s['surplaces_claimed'], 25]],
            'double_surplace' => [$s['max_game_surplaces'] >= 2, [$s['max_game_surplaces'], 2]],
            'survivor_draw'   => [$s['draws'] >= 5, [$s['draws'], 5]],
            'draws_15'        => [$s['draws'] >= 15, [$s['draws'], 15]],
            'blitz_win'       => [$s['blitz_win'], null],
            'crushing_win'    => [$s['crushing_win'], null],
            'comeback_win'    => [$s['comeback_win'], null],

            // 4. Dames & Couronnements
            'first_king'    => [$s['total_promotions'] >= 1, null],
            'kings_10'      => [$s['total_promotions'] >= 10, [$s['total_promotions'], 10]],
            'kings_50'      => [$s['total_promotions'] >= 50, [$s['total_promotions'], 50]],
            'kings_150'     => [$s['total_promotions'] >= 150, [$s['total_promotions'], 150]],
            'double_queen'  => [$s['max_game_promotions'] >= 2, [$s['max_game_promotions'], 2]],
            'triple_queen'  => [$s['max_game_promotions'] >= 3, [$s['max_game_promotions'], 3]],
            'queen_slayer'  => [$s['max_piece_captures'] >= 5, [$s['max_piece_captures'], 5]],
            'queen_rampage' => [$s['max_piece_captures'] >= 7, [$s['max_piece_captures'], 7]],
            'early_crown'   => [$s['early_crown'], null],
            'royal_finish'  => [$s['royal_finish'], null],
            'no_queen_win'  => [$s['no_queen_win'], null],
            'king_hunter'   => [$s['kings_captured'] >= 10, [$s['kings_captured'], 10]],

            // 5. Puzzles & Défis
            'puzzles_1'   => [$s['puzzles'] >= 1, [$s['puzzles'], 1]],
            'puzzles_10'  => [$s['puzzles'] >= 10, [$s['puzzles'], 10]],
            'puzzles_25'  => [$s['puzzles'] >= 25, [$s['puzzles'], 25]],
            'puzzles_50'  => [$s['puzzles'] >= 50, [$s['puzzles'], 50]],
            'puzzles_100' => [$s['puzzles'] >= 100, [$s['puzzles'], 100]],
            'puzzles_200' => [$s['puzzles'] >= 200, [$s['puzzles'], 200]],
            'puzzles_300' => [$s['puzzles'] >= 300, [$s['puzzles'], 300]],
            'tactics_5'   => [$s['tactics'] >= 5, [$s['tactics'], 5]],
            'tactics_25'  => [$s['tactics'] >= 25, [$s['tactics'], 25]],
            'tactics_75'  => [$s['tactics'] >= 75, [$s['tactics'], 75]],
            'daily_1'     => [$s['daily_best'] >= 1, [$s['daily_best'], 1]],
            'daily_3'     => [$s['daily_best'] >= 3, [$s['daily_best'], 3]],
            'daily_7'     => [$s['daily_best'] >= 7, [$s['daily_best'], 7]],
            'daily_21'    => [$s['daily_best'] >= 21, [$s['daily_best'], 21]],

            // 6. Compétition, IA & Social
            'beat_easy'      => [$s['beat_easy'], null],
            'beat_medium'    => [$s['beat_medium'], null],
            'beat_hard'      => [$s['beat_hard'], null],
            'beat_expert'    => [$s['expert_wins'] >= 1, null],
            'expert_5'       => [$s['expert_wins'] >= 5, [$s['expert_wins'], 5]],
            'ranked_first'   => [$s['ranked_games'] >= 1, null],
            'ranked_10'      => [$s['ranked_wins'] >= 10, [$s['ranked_wins'], 10]],
            'ranked_30'      => [$s['ranked_wins'] >= 30, [$s['ranked_wins'], 30]],
            'league_silver'  => [$tier >= 2, null],
            'league_gold'    => [$tier >= 3, null],
            'league_diamond' => [$tier >= 4, null],
            'tournament_win' => [$s['tournament_win'], null],
            'friends_1'      => [$s['friends'] >= 1, [$s['friends'], 1]],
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
            } elseif (! $ok && $have->has($code)) {
                // Retire les succès précédemment obtenus contre l'IA ou en défi amical
                DB::table('user_badges')->where('user_id', $u->id)->where('code', $code)->delete();
                $have->forget($code);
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

    /** Évalue et renvoie uniquement les objets complets des succès nouvellement débloqués. */
    public function checkNew(User $u): array
    {
        $res = $this->evaluate($u);
        if (empty($res['new'])) {
            return [];
        }
        $newSet = array_flip($res['new']);

        return array_values(array_filter($res['badges'], fn (array $b) => isset($newSet[$b['code']])));
    }

    private function stats(User $u): array
    {
        $games = Game::query()->where('status', 'finished')->where('training', false)
            ->whereHas('players', fn ($q) => $q->where('user_id', $u->id))
            ->with('players.user')->orderByDesc('id')->limit(1000)->get()->sortBy('id')->values();

        // Identifie les amis acceptés et les parties privées / défis / revanches
        $friendIds = Friendship::query()->where('status', 'accepted')
            ->where(fn ($q) => $q->where('requester_id', $u->id)->orWhere('receiver_id', $u->id))
            ->get(['requester_id', 'receiver_id'])
            ->map(fn ($f) => (int) $f->requester_id === (int) $u->id ? (int) $f->receiver_id : (int) $f->requester_id)
            ->flip();

        $privateGameIds = ($games->isNotEmpty() && Schema::hasTable('game_invites'))
            ? DB::table('game_invites')->whereIn('game_id', $games->pluck('id'))->pluck('game_id')->flip()
            : collect();

        $publicGames = $games->filter(function (Game $g) use ($u, $friendIds, $privateGameIds) {
            $opp = $g->players->first(fn ($p) => (int) $p->user_id !== (int) $u->id);
            $isAi = $g->ai_difficulty !== null || ($opp && $opp->user && $opp->user->is_bot);
            if ($isAi) {
                return false;
            }
            $oppId = $opp ? (int) $opp->user_id : 0;
            $isPrivate = $privateGameIds->has($g->id);
            $isFriendCasual = ($g->game_mode->value !== 'ranked' && ($g->tournament_id ?? null) === null && $oppId > 0 && $friendIds->has($oppId));

            return ! $isPrivate && ! $isFriendCasual;
        });

        $events = $publicGames->isEmpty() ? collect() : GameEvent::query()
            ->whereIn('game_id', $publicGames->pluck('id'))
            ->whereIn('event_type', ['move', 'capture', 'promotion', 'surplace_claimed'])
            ->orderBy('id')->get(['game_id', 'event_type', 'payload'])->groupBy('game_id');

        $o = [
            'games'               => 0,
            'wins'                => 0,
            'draws'               => 0,
            'best_streak'         => 0,
            'best_unbeaten'       => 0,
            'total_captures'      => 0,
            'kings_captured'      => 0,
            'max_chain'           => 0,
            'chains_3_plus'       => 0,
            'max_piece_captures'  => 0,
            'total_promotions'    => 0,
            'max_game_promotions' => 0,
            'surplaces_claimed'   => 0,
            'max_game_surplaces'  => 0,
            'clean_wins'          => 0,
            'blitz_win'           => false,
            'crushing_win'        => false,
            'comeback_win'        => false,
            'early_crown'         => false,
            'royal_finish'        => false,
            'no_queen_win'        => false,
            'beat_easy'           => false,
            'beat_medium'         => false,
            'beat_hard'           => false,
            'expert_wins'         => 0,
            'ranked_games'        => 0,
            'ranked_wins'         => 0,
        ];
        $winRun = 0;
        $unbeatenRun = 0;

        foreach ($games as $g) {
            $me = $g->players->first(fn ($p) => (int) $p->user_id === (int) $u->id);
            if (! $me) {
                continue;
            }
            $opp = $g->players->first(fn ($p) => (int) $p->user_id !== (int) $u->id);
            $isAi = $g->ai_difficulty !== null || ($opp && $opp->user && $opp->user->is_bot);
            $isDraw = $g->winner_id === null;
            $won = ! $isDraw && (int) $g->winner_id === (int) $u->id;

            // Les parties contre l'IA comptent UNIQUEMENT pour les succès IA
            if ($isAi) {
                if ($won) {
                    $diff = (string) ($g->ai_difficulty ?? '');
                    if ($diff === 'easy') {
                        $o['beat_easy'] = true;
                    } elseif ($diff === 'medium') {
                        $o['beat_medium'] = true;
                    } elseif ($diff === 'hard') {
                        $o['beat_hard'] = true;
                    } elseif ($diff === 'expert') {
                        $o['expert_wins']++;
                    }
                }
                continue;
            }

            // Exclut les défis privés, revanches et parties amicales entre amis
            $oppId = $opp ? (int) $opp->user_id : 0;
            $isPrivate = $privateGameIds->has($g->id);
            $isFriendCasual = ($g->game_mode->value !== 'ranked' && ($g->tournament_id ?? null) === null && $oppId > 0 && $friendIds->has($oppId));
            if ($isPrivate || $isFriendCasual) {
                continue;
            }

            $o['games']++;
            $col = $me->color->value;
            $letter = $col === 'black' ? 'B' : 'W';
            $isRanked = $g->game_mode->value === 'ranked';

            if ($isRanked) {
                $o['ranked_games']++;
            }

            $chainRun = 0;
            $lastPiece = null;
            $suffered = false;
            $gameSurplaces = 0;
            $gamePromotions = 0;
            $pieceCaptures = [];
            $promotedPieces = [];
            $myTurns = 0;
            $myRemaining = 12;
            $hadLastStand = false;
            $earlyCrownInGame = false;

            foreach ($events->get($g->id, collect()) as $e) {
                $p = is_array($e->payload) ? $e->payload : (json_decode((string) $e->payload, true) ?: []);

                if ($e->event_type === 'capture') {
                    $pid = (string) ($p['piece_id'] ?? '');
                    $capId = (string) ($p['captured_piece_id'] ?? '');

                    if ($pid === $lastPiece) {
                        $chainRun++;
                    } else {
                        $chainRun = 1;
                        $lastPiece = $pid;
                        if (substr($pid, 0, 1) === $letter) {
                            $myTurns++;
                        }
                    }

                    if (substr($pid, 0, 1) === $letter) {
                        $o['total_captures']++;
                        $o['max_chain'] = max($o['max_chain'], $chainRun);
                        if ($chainRun === 3) {
                            $o['chains_3_plus']++;
                        }
                        $pieceCaptures[$pid] = ($pieceCaptures[$pid] ?? 0) + 1;
                        $o['max_piece_captures'] = max($o['max_piece_captures'], $pieceCaptures[$pid]);

                        if ($capId !== '' && isset($promotedPieces[$capId])) {
                            $o['kings_captured']++;
                            unset($promotedPieces[$capId]);
                        }
                    } elseif ($capId !== '' && substr($capId, 0, 1) === $letter) {
                        $myRemaining = max(0, $myRemaining - 1);
                        unset($promotedPieces[$capId]);
                        if ($myRemaining === 1) {
                            $hadLastStand = true;
                        }
                    }
                } elseif ($e->event_type === 'promotion') {
                    $pid = (string) ($p['piece_id'] ?? '');
                    if ($pid !== '') {
                        $promotedPieces[$pid] = true;
                    }
                    if (substr($pid, 0, 1) === $letter) {
                        $o['total_promotions']++;
                        $gamePromotions++;
                        $o['max_game_promotions'] = max($o['max_game_promotions'], $gamePromotions);
                        if ($myTurns > 0 && $myTurns <= 6) {
                            $earlyCrownInGame = true;
                        }
                    }
                } else {
                    $chainRun = 0;
                    $lastPiece = null;
                    if ($e->event_type === 'move') {
                        $pid = (string) ($p['piece_id'] ?? '');
                        if (substr($pid, 0, 1) === $letter) {
                            $myTurns++;
                        }
                    } elseif ($e->event_type === 'surplace_claimed') {
                        $pid = (string) ($p['piece_id'] ?? '');
                        if (($p['claimed_by'] ?? null) === $col) {
                            $o['surplaces_claimed']++;
                            $gameSurplaces++;
                            $o['max_game_surplaces'] = max($o['max_game_surplaces'], $gameSurplaces);
                        } else {
                            $suffered = true;
                            if ($pid !== '' && substr($pid, 0, 1) === $letter) {
                                $myRemaining = max(0, $myRemaining - 1);
                                unset($promotedPieces[$pid]);
                                if ($myRemaining === 1) {
                                    $hadLastStand = true;
                                }
                            }
                        }
                    }
                }
            }

            if ($earlyCrownInGame) {
                $o['early_crown'] = true;
            }

            if ($won) {
                $o['wins']++;
                $winRun++;
                $unbeatenRun++;
                $o['best_streak'] = max($o['best_streak'], $winRun);
                $o['best_unbeaten'] = max($o['best_unbeaten'], $unbeatenRun);

                if (! $suffered) {
                    $o['clean_wins']++;
                }
                if ($isRanked) {
                    $o['ranked_wins']++;
                }
                if ($myTurns > 0 && $myTurns <= 14) {
                    $o['blitz_win'] = true;
                }
                if ($myRemaining >= 6) {
                    $o['crushing_win'] = true;
                }
                if ($hadLastStand) {
                    $o['comeback_win'] = true;
                }
                if ($gamePromotions === 0) {
                    $o['no_queen_win'] = true;
                }
                $mySurvivingQueens = count(array_filter(
                    array_keys($promotedPieces),
                    fn ($pid) => substr((string) $pid, 0, 1) === $letter
                ));
                if ($mySurvivingQueens >= 2) {
                    $o['royal_finish'] = true;
                }
            } elseif ($isDraw) {
                $o['draws']++;
                $winRun = 0;
                $unbeatenRun++;
                $o['best_unbeaten'] = max($o['best_unbeaten'], $unbeatenRun);
            } else {
                $winRun = 0;
                $unbeatenRun = 0;
            }
        }

        $o['tournament_win'] = Tournament::query()->where('winner_id', $u->id)->where('status', 'finished')->exists();
        $o['friends'] = $friendIds->count();

        if (Schema::hasTable('puzzle_solves')) {
            $o['puzzles'] = DB::table('puzzle_solves')->where('user_id', $u->id)->count();
            $o['tactics'] = (Schema::hasTable('puzzles') && Schema::hasColumn('puzzles', 'kind'))
                ? DB::table('puzzle_solves')
                    ->join('puzzles', 'puzzles.id', '=', 'puzzle_solves.puzzle_id')
                    ->where('puzzle_solves.user_id', $u->id)
                    ->where('puzzles.kind', 'tactic')
                    ->count()
                : 0;
        } else {
            $o['puzzles'] = 0;
            $o['tactics'] = 0;
        }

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
