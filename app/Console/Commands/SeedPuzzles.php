<?php

namespace App\Console\Commands;

use App\Enums\Game\PieceColor;
use App\Services\Game\PuzzleService;
use Illuminate\Console\Command;

class SeedPuzzles extends Command
{
    protected $signature = 'galsen:seed-puzzles';
    protected $description = 'Ajoute des puzzles tactiques variés (objectif calculé par le moteur).';

    private const SETS = [
        // --- DOUBLES PRISES & CHOIX DU BON PION ---
        ['Double prise centrale', 'black', ['..b..', '..w..', '...w.', '.....', 'w...b']],
        ['Croisement tactique', 'white', ['.....', '..b..', '...bw', '.....', 'b...w']],
        ['Le bon pion', 'black', ['.b.b.', '.w.w.', '.....', '...w.', 'w....']],
        ['Le grand tour blanc', 'white', ['w...b', '.....', '.b...', 'b....', '.b.bw']],

        // --- PROMOTION EN DAME EN PLEINE COMBINAISON ---
        ['Couronnement blanc', 'white', ['.b...', '...b.', '...w.', '.....', 'b...w']],
        ['Promotion & rafale noire', 'black', ['bw...', '..w..', '.....', '..w..', '...w.']],
        ['Promotion & rafale blanche', 'white', ['.b...', '..b..', '.....', '..b..', '...bw']],

        // --- TRIPLES RAFALES ---
        ['Triple prise à gauche', 'black', ['b.b.b', '..w..', '.w...', 'w....', '....w']],
        ['Triple prise à droite', 'black', ['b.b.b', '..w..', '...w.', '....w', 'w....']],
        ['Les blancs attaquent', 'white', ['....b', 'b....', '.b...', '..b..', 'w.w.w']],
        ['Le serpent du damier', 'black', ['bw...', '..w..', '...w.', '.....', 'w...b']],
        ['L’escalier blanc', 'white', ['.....', '..b..', '.b...', 'b....', 'w...b']],

        // --- FRAPPES DE LA DAME À DISTANCE ---
        ['Balayage royal', 'black', ['B.w..', '.....', 'w.w.w', '...b.', '..w..']],
        ['Frappe de la Dame blanche', 'white', ['..b.W', '.....', '.b...', '...b.', 'b...w']],
        ['Le diamant du Roi', 'black', ['..w.B', '.....', 'w...w', '.....', '..w..']],

        // --- QUADRUPLES & QUINTUPLES COMBOS (BOSS) ---
        ['Quadruple rafale', 'black', ['bw.w.', '....w', '...w.', '.....', 'w...b']],
        ['Le labyrinthe final', 'black', ['bw.w.', '....w', 'w....', '.b..w', '..w..']],
        ['Grand chelem (5 prises)', 'black', ['bw.w.', '....w', '...w.', '..w..', '.....']],
    ];

    public function handle(PuzzleService $svc): int
    {
        foreach (self::SETS as [$title, $color, $rows]) {
            $n = ['B' => 0, 'W' => 0];
            $board = array_map(fn ($row) => array_map(function ($ch) use (&$n) {
                if ($ch === '.') {
                    return null;
                }
                $k = strtoupper($ch);
                $n[$k]++;

                return ['id' => $k . $n[$k], 'color' => $k === 'B' ? 'black' : 'white', 'type' => $ch === $k ? 'king' : 'normal'];
            }, str_split($row)), $rows);

            $goal = $svc->max($svc->state($board, PieceColor::from($color)));

            if ($goal < 2) {
                $this->warn("$title : objectif $goal, ignoré.");
                continue;
            }

            $this->info("$title : objectif $goal " . ($svc->store($board, $color, $goal, $title) ? '(ajouté)' : '(déjà présent)'));
        }

        return self::SUCCESS;
    }
}
