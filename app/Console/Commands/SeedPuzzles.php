<?php

namespace App\Console\Commands;

use App\Enums\Game\PieceColor;
use App\Services\Game\PuzzleService;
use Illuminate\Console\Command;

class SeedPuzzles extends Command
{
    protected $signature = 'galsen:seed-puzzles';
    protected $description = 'Ajoute les puzzles de départ (objectif calculé par le moteur).';

    private const SETS = [
        ['Triple prise à gauche', 'black', ['b.b.b', '..w..', '.w...', 'w....', '....w']],
        ['Triple prise à droite', 'black', ['b.b.b', '..w..', '...w.', '....w', 'w....']],
        ['Le bon pion', 'black', ['.b.b.', '.w.w.', '.....', '...w.', 'w....']],
        ['Le roi à distance', 'black', ['b...b', '.....', 'B.w..', '...w.', '....w']],
        ['Les blancs attaquent', 'white', ['....b', 'b....', '.b...', '..b..', 'w.w.w']],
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
