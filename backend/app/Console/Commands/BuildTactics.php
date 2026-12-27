<?php

namespace App\Console\Commands;

use App\Enums\Game\PieceColor;
use App\Models\Puzzle;
use App\Services\Game\PuzzleService;
use App\Services\Game\TacticalSolverService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BuildTactics extends Command
{
    protected $signature = 'galsen:build-tactics {target=300} {--fresh : Reconstruit une base propre issue de vraies parties}';
    protected $description = 'Génère des puzzles tactiques uniques par auto-jeu et solveur Alpha-Beta Minimax.';

    public function handle(PuzzleService $svc, TacticalSolverService $solver): int
    {
        $target = max(20, (int) $this->argument('target'));

        $solvedByHash = [];
        if ($this->option('fresh')) {
            $rows = DB::table('puzzle_solves')
                ->join('puzzles', 'puzzles.id', '=', 'puzzle_solves.puzzle_id')
                ->get(['puzzle_solves.user_id', 'puzzles.hash']);
            foreach ($rows as $r) {
                $solvedByHash[$r->hash][] = $r->user_id;
            }
            DB::table('puzzle_solves')->delete();
            DB::table('puzzles')->delete();
        }

        // 60% de scénarios tactiques en plusieurs coups (avec riposte de l'ordi) + 40% de rafales réelles
        $maxTactics = (int) round($target * 0.60);
        $maxCombos = $target - $maxTactics;

        $tacticCount = 0;
        $comboCount = 0;
        $seenFull = [];
        $seenTrim = [];
        $motifCounts = [];

        foreach (Puzzle::all() as $p) {
            $kind = $p->kind ?? 'combo';
            $keys = $svc->symmetryKeys($p->board, $p->color);
            $seenFull[$keys['full']] = true;
            $seenTrim[$keys['trim']] = true;
            if ($kind === 'tactic') {
                $tacticCount++;
            } else {
                $comboCount++;
            }
        }

        $total = $tacticCount + $comboCount;
        $this->info("Départ : $total puzzle(s). Simulation de parties et analyse Alpha-Beta en cours…");

        $games = 0;
        $maxGames = 900;

        while ($total < $target && $games < $maxGames) {
            $games++;
            $snapshots = $solver->playSimulatedGame();
            shuffle($snapshots);

            foreach ($snapshots as $state) {
                if ($total % 50 === 0 && $total > 0) { $this->line(" ... $total / $target puzzles trouvés"); }
                if ($total >= $target) {
                    break;
                }

                $rows = $svc->normalizeBoard($solver->stateToRows($state));
                $color = $state->currentPlayer->value;
                $keys = $svc->symmetryKeys($rows, $color);

                if (isset($seenFull[$keys['full']]) || isset($seenTrim[$keys['trim']])) {
                    continue;
                }

                $cleanState = $svc->state($rows, PieceColor::from($color));
                $found = $solver->extractPuzzle($cleanState);
                if ($found === null) {
                    continue;
                }

                if ($found['kind'] === 'tactic' && $tacticCount >= $maxTactics) {
                    continue;
                }
                if ($found['kind'] === 'combo' && $comboCount >= $maxCombos) {
                    continue;
                }

                $sol = $found['kind'] === 'tactic' ? [
                    'target_score' => $found['target_score'],
                    'gain'         => $found['gain'],
                    'motif'        => $found['motif'],
                    'first_steps'  => $found['first_steps'],
                    'reply_steps'  => $found['reply_steps'],
                ] : null;

                $side = $color === 'black' ? 'Trait aux Noirs' : 'Trait aux Blancs';

                if ($svc->store($rows, $color, $found['goal'], $side, null, $found['kind'], $sol)) {
                    $seenFull[$keys['full']] = true;
                    $seenTrim[$keys['trim']] = true;
                    if ($found['kind'] === 'tactic') {
                        $tacticCount++;
                    } else {
                        $comboCount++;
                    }
                    $motifCounts[$found['motif']] = ($motifCounts[$found['motif']] ?? 0) + 1;
                    $total++;
                }
            }
        }

        if (! empty($solvedByHash)) {
            foreach (Puzzle::all() as $p) {
                foreach ($solvedByHash[$p->hash] ?? [] as $uid) {
                    DB::table('puzzle_solves')->insertOrIgnore([
                        'user_id' => $uid, 'puzzle_id' => $p->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }

        $this->info("Terminé en $games partie(s) simulée(s) : $total puzzle(s) uniques en base ($tacticCount scénarios tactiques, $comboCount rafales).");
        foreach ($motifCounts as $m => $c) {
            $this->line(" - $m : $c");
        }

        return self::SUCCESS;
    }
}
