<?php

namespace App\Console\Commands;

use App\Enums\Game\PieceColor;
use App\Services\Game\PuzzleService;
use Illuminate\Console\Command;

class SeedPuzzles extends Command
{
    protected $signature = 'galsen:seed-puzzles';
    protected $description = 'Ajoute les puzzles de départ (combinaisons + scénarios tactiques orthogonaux).';

    private const COMBOS = [
        ['black', ['..b..', '..w..', '...w.', '.....', 'w...b']],
        ['white', ['.....', '..b..', '...bw', '.....', 'b...w']],
        ['black', ['.b.b.', '.w.w.', '.....', '...w.', 'w....']],
        ['white', ['w...b', '.....', '.b...', 'b....', '.b.bw']],
        ['white', ['.b...', '...b.', '...w.', '.....', 'b...w']],
        ['black', ['bw...', '..w..', '.....', '..w..', '...w.']],
        ['white', ['.b...', '..b..', '.....', '..b..', '...bw']],
        ['black', ['b.b.b', '..w..', '.w...', 'w....', '....w']],
        ['black', ['b.b.b', '..w..', '...w.', '....w', 'w....']],
        ['white', ['....b', 'b....', '.b...', '..b..', 'w.w.w']],
        ['black', ['bw...', '..w..', '...w.', '.....', 'w...b']],
        ['white', ['.....', '..b..', '.b...', 'b....', 'w...b']],
        ['black', ['B.w..', '.....', 'w.w.w', '...b.', '..w..']],
        ['white', ['..b.W', '.....', '.b...', '...b.', 'b...w']],
        ['black', ['..w.B', '.....', 'w...w', '.....', '..w..']],
        ['black', ['bw.w.', '....w', '...w.', '.....', 'w...b']],
        ['black', ['bw.w.', '....w', 'w....', '.b..w', '..w..']],
        ['black', ['bw.w.', '....w', '...w.', '..w..', '.....']],
    ];

    // Scénarios tactiques orthogonaux en plusieurs coups (appât/sacrifice, fourchette de Dame, promotion tactique)
    private const TACTICS = [
        // 1. Appât sacrificiel : offre un pion pour attirer l'adversaire dans une double rafale
        ['black', ['.bb..', 'w....', '...w.', '.....', '....b']],
        ['black', ['..bb.', '....w', '.w...', '.....', 'b....']],
        ['white', ['w....', '.....', '.b...', '....b', '.ww..']],
        ['white', ['....w', '.....', '...b.', 'b....', '..ww.']],
        // 2. Fourchette orthogonale de Dame : menace deux pièces sur ligne et colonne
        ['black', ['....B', '...w.', '.w...', '.....', 'b...w']],
        ['white', ['b...W', '.....', '.b...', '...b.', '....w']],
        ['black', ['B....', '.w...', '...w.', '.....', 'w...b']],
        ['white', ['....b', '.....', '...b.', '.b...', '....W']],
        // 3. Promotion tactique : avance à Dame en préparant une frappe imparable
        ['black', ['.....', '.....', '..w..', 'b....', '..w.w']],
        ['white', ['..b.b', '....w', '..b..', '.....', '.....']],
        ['black', ['.....', '..w..', '.....', '....b', '.w..w']],
        ['white', ['.b..b', 'b....', '.....', '..b..', '.....']],
    ];

    public function handle(PuzzleService $svc): int
    {
        $cAdded = 0;
        foreach (self::COMBOS as [$color, $rows]) {
            $board = $this->parse($rows);
            $goal = $svc->max($svc->state($board, PieceColor::from($color)));
            if ($goal >= 2 && $svc->store($board, $color, $goal, $svc->lowHintTitle('combo', $color), null, 'combo')) {
                $cAdded++;
            }
        }

        $tAdded = 0;
        foreach (self::TACTICS as [$color, $rows]) {
            $board = $this->parse($rows);
            $tactic = $svc->findWinningTactic($svc->state($board, PieceColor::from($color)));
            if ($tactic !== null && $svc->store($board, $color, 2, $svc->lowHintTitle('tactic', $color), null, 'tactic', $tactic)) {
                $tAdded++;
            }
        }

        $this->info("Seed terminé : +$cAdded combo(s), +$tAdded scénario(s) tactique(s).");

        return self::SUCCESS;
    }

    private function parse(array $rows): array
    {
        $n = ['B' => 0, 'W' => 0];
        $board = [];
        foreach ($rows as $row) {
            $bRow = [];
            foreach (str_split($row) as $ch) {
                if ($ch === '.') {
                    $bRow[] = null;
                    continue;
                }
                $k = strtoupper($ch);
                $n[$k]++;
                $bRow[] = [
                    'id'    => $k . $n[$k],
                    'color' => $k === 'B' ? 'black' : 'white',
                    'type'  => $ch === $k ? 'king' : 'normal',
                ];
            }
            $board[] = $bRow;
        }

        return $board;
    }
}
