<?php

namespace App\Console\Commands;

use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\PuzzleService;
use App\Services\Game\ReplayService;
use Illuminate\Console\Command;

class MinePuzzles extends Command
{
    protected $signature = 'galsen:mine-puzzles {--limit=100}';
    protected $description = 'Extrait des puzzles (2 à 6 prises en un tour) des parties terminées.';

    public function handle(PuzzleService $svc, ReplayService $replay): int
    {
        $added = 0;

        foreach (Game::query()->where('status', 'finished')->latest('id')->limit((int) $this->option('limit'))->get() as $g) {
            $frames = $replay->build($g)['frames'];
            $perGame = 0;

            foreach ($frames as $k => $f) {
                if ($perGame >= 2 || $k === 0 || $f['color'] === null || ! empty($f['note']) || ! in_array($f['kind'], ['move', 'capture'], true)) {
                    continue;
                }
                $next = $frames[$k + 1] ?? null;
                if ($next === null || ! empty($next['chain'])) {
                    continue;
                }

                $flat = collect($f['board'])->flatten(1)->filter();
                if ($flat->where('color', 'black')->count() < 2 || $flat->where('color', 'white')->count() < 2) {
                    continue;
                }

                $color = $f['color'] === 'black' ? 'white' : 'black';
                $max = $svc->max($svc->state($f['board'], PieceColor::from($color)));

                if ($max >= 2 && $max <= 6 && $svc->store($f['board'], $color, $max, 'Position de la partie #' . $g->id, $g->id)) {
                    $added++;
                    $perGame++;
                }
            }
        }

        $this->info("$added puzzle(s) ajouté(s).");

        return self::SUCCESS;
    }
}
