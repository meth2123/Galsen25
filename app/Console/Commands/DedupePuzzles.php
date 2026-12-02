<?php

namespace App\Console\Commands;

use App\Models\Puzzle;
use App\Services\Game\PuzzleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DedupePuzzles extends Command
{
    protected $signature = 'galsen:dedupe-puzzles';
    protected $description = 'Calcule l’empreinte des puzzles et supprime les doublons (miroirs compris).';

    public function handle(PuzzleService $svc): int
    {
        $groups = [];
        foreach (Puzzle::query()->orderBy('id')->get() as $p) {
            $canon = $svc->canon($p->board, $p->color);
            DB::table('puzzles')->where('id', $p->id)->update(['canon' => $canon]);
            $groups[$canon][] = $p->id;
        }

        $removed = 0;
        foreach ($groups as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            $used = fn ($id) => DB::table('puzzle_solves')->where('puzzle_id', $id)->exists()
                || DB::table('daily_solves')->where('puzzle_id', $id)->exists();
            $keep = collect($ids)->first($used) ?? $ids[0];

            foreach ($ids as $id) {
                if ($id !== $keep && ! $used($id)) {
                    DB::table('puzzles')->where('id', $id)->delete();
                    $removed++;
                }
            }
        }

        $this->info($removed . ' doublon(s) supprimé(s), ' . Puzzle::count() . ' puzzle(s) restant(s).');

        return self::SUCCESS;
    }
}
