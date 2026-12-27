<?php

namespace App\Console\Commands;

use App\Enums\Game\PieceColor;
use App\Models\Puzzle;
use App\Services\Game\PuzzleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecheckPuzzles extends Command
{
    protected $signature = 'galsen:recheck-puzzles';
    protected $description = 'Recalcule l’objectif de chaque puzzle avec les règles actuelles.';

    public function handle(PuzzleService $svc): int
    {
        $fixed = 0;
        $removed = 0;

        foreach (Puzzle::query()->orderBy('id')->get() as $p) {
            $max = $svc->max($svc->state($p->board, PieceColor::from($p->color)));
            $used = DB::table('puzzle_solves')->where('puzzle_id', $p->id)->exists() || DB::table('daily_solves')->where('puzzle_id', $p->id)->exists();

            if ($max < 2 && ! $used) {
                $p->delete();
                $removed++;
            } elseif ($max >= 1 && $max !== (int) $p->goal) {
                $p->update(['goal' => max($max, 1)]);
                $fixed++;
            }
        }

        $this->info("$fixed objectif(s) corrigé(s), $removed puzzle(s) supprimé(s), " . Puzzle::count() . ' restant(s).');

        return self::SUCCESS;
    }
}
