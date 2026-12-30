<?php

namespace App\Console\Commands;

use App\Enums\Game\PieceColor;
use App\Models\Puzzle;
use App\Services\Game\PuzzleService;
use Illuminate\Console\Command;

class GeneratePuzzles extends Command
{
    protected $signature = 'galsen:generate-puzzles {target=500}';
    protected $description = 'Génère jusqu’à 500 puzzles uniques classables du plus facile au plus difficile.';

    public function handle(PuzzleService $svc): int
    {
        $target = max(10, (int) $this->argument('target'));

        $quotas = [
            'easy2'  => (int) round($target * 0.14), // Doubles prises directes (début du parcours)
            'trap2'  => (int) round($target * 0.16), // Doubles prises avec leurre / choix
            'tactic' => (int) round($target * 0.34), // Scénarios tactiques en plusieurs coups
            'triple' => (int) round($target * 0.16), // Triples rafales
            'promo'  => (int) round($target * 0.07), // Promotions en plein combo
            'king'   => (int) round($target * 0.07), // Frappes de Dame
            'boss'   => 0,                           // Quadruples & Quintuples combos
        ];
        $quotas['boss'] = max(1, $target - array_sum($quotas));

        $counts = array_fill_keys(array_keys($quotas), 0);
        $seenCanon = [];
        $pathCounts = [];
        $total = 0;

        foreach (Puzzle::all() as $p) {
            $kind = $p->kind ?? 'combo';
            $canon = $svc->canonicalSignature($p->board, $p->color);
            $seenCanon[$kind . ':' . $canon] = true;

            $info = $svc->analyze($svc->state($p->board, PieceColor::from($p->color)));
            if ($kind === 'tactic') {
                $counts['tactic']++;
                $sol = is_string($p->solution) ? (json_decode($p->solution, true) ?: []) : ($p->solution ?? []);
                $pKey = 'tactic:' . ($sol['motif'] ?? 'x') . ':' . json_encode($sol['first_steps'] ?? []);
                $pathCounts[$pKey] = ($pathCounts[$pKey] ?? 0) + 1;
            } else {
                $b = $this->classifyCombo($info);
                if ($b !== null && isset($counts[$b])) {
                    $counts[$b]++;
                }
                if ($info['path'] !== '') {
                    $pKey = 'combo:' . $p->color . ':' . $info['path'];
                    $pathCounts[$pKey] = ($pathCounts[$pKey] ?? 0) + 1;
                }
            }
            $total++;
        }

        $this->info("Départ : $total puzzle(s) uniques en base. Objectif : $target.");

        $attempts = 0;
        $maxAttempts = 350000;
        $added = 0;

        while ($total < $target && $attempts < $maxAttempts) {
            $attempts++;

            $openBuckets = array_keys(array_filter($quotas, fn ($q, $k) => $counts[$k] < $q, ARRAY_FILTER_USE_BOTH));
            if (empty($openBuckets)) {
                break;
            }
            $want = $openBuckets[array_rand($openBuckets)];
            $color = random_int(0, 1) === 0 ? 'black' : 'white';

            if ($want === 'tactic') {
                $rows = $this->synthesizeTactic($color);
                if ($rows === null) {
                    continue;
                }
                $canon = $svc->canonicalSignature($rows, $color);
                if (isset($seenCanon['tactic:' . $canon])) {
                    continue;
                }

                $tactic = $svc->findWinningTactic($svc->state($rows, PieceColor::from($color)));
                if ($tactic === null) {
                    continue;
                }

                $pKey = 'tactic:' . $tactic['motif'] . ':' . json_encode($tactic['first_steps']);
                if (($pathCounts[$pKey] ?? 0) >= 3) {
                    continue;
                }

                if ($svc->store($rows, $color, 2, $svc->lowHintTitle('tactic', $color), null, 'tactic', $tactic)) {
                    $seenCanon['tactic:' . $canon] = true;
                    $pathCounts[$pKey] = ($pathCounts[$pKey] ?? 0) + 1;
                    $counts['tactic']++;
                    $total++;
                    $added++;
                }
                continue;
            }

            $built = $this->synthesizeCombo($color, $want);
            if ($built === null) {
                continue;
            }
            [$rows] = $built;

            $canon = $svc->canonicalSignature($rows, $color);
            if (isset($seenCanon['combo:' . $canon])) {
                continue;
            }

            $state = $svc->state($rows, PieceColor::from($color));
            $info = $svc->analyze($state);
            $goal = $info['count'];

            if ($goal < 2 || $goal > 6 || $info['path'] === '') {
                continue;
            }

            $pKey = 'combo:' . $color . ':' . $info['path'];
            if (($pathCounts[$pKey] ?? 0) >= 3) {
                continue;
            }

            $bucket = $this->classifyCombo($info);
            if ($bucket === null || $counts[$bucket] >= $quotas[$bucket]) {
                continue;
            }

            if ($svc->store($rows, $color, $goal, $svc->lowHintTitle('combo', $color), null, 'combo')) {
                $seenCanon['combo:' . $canon] = true;
                $pathCounts[$pKey] = ($pathCounts[$pKey] ?? 0) + 1;
                $counts[$bucket]++;
                $total++;
                $added++;
            }
        }

        $this->info("Terminé : +$added puzzle(s) ajoutés (Total en base : $total / $target).");
        foreach ($counts as $k => $v) {
            $this->line(" - $k : $v / {$quotas[$k]}");
        }

        return self::SUCCESS;
    }

    private function classifyCombo(array $info): ?string
    {
        $n = $info['count'];
        if ($n >= 4) {
            return 'boss';
        }
        if ($info['promoted_mid']) {
            return 'promo';
        }
        if ($n === 3) {
            return 'triple';
        }
        if ($info['promoted']) {
            return 'promo';
        }
        if ($info['with_king']) {
            return 'king';
        }
        if ($n === 2) {
            return ($info['options'] ?? 1) >= 2 ? 'trap2' : 'easy2';
        }

        return null;
    }

    private function synthesizeTactic(string $color): ?array
    {
        $grid = array_fill(0, 5, array_fill(0, 5, '.'));
        $att = $color === 'black' ? 'b' : 'w';
        $def = $color === 'black' ? 'w' : 'b';
        $fwd = $color === 'black' ? 1 : -1;

        $mode = random_int(1, 3);

        if ($mode === 1) {
            $sr = $color === 'black' ? random_int(0, 2) : random_int(2, 4);
            $sc = random_int(1, 3);
            $dc = random_int(0, 1) === 0 ? -1 : 1;
            $baitStartR = $sr;
            $baitStartC = $sc + $dc;
            $baitToR = $sr + $fwd;
            $baitToC = $baitStartC;
            $jumperR = $baitToR;
            $jumperC = $baitStartC + $dc;
            $land1R = $baitToR;
            $land1C = $sc;
            $land2R = $land1R + 2 * $fwd;
            $land2C = $sc;
            $victim2R = $land1R + $fwd;
            $victim2C = $sc;

            $coords = [
                [$sr, $sc], [$baitStartR, $baitStartC], [$baitToR, $baitToC],
                [$jumperR, $jumperC], [$land1R, $land1C], [$victim2R, $victim2C], [$land2R, $land2C],
            ];
            foreach ($coords as [$rr, $cc]) {
                if ($rr < 0 || $rr > 4 || $cc < 0 || $cc > 4) {
                    return null;
                }
            }

            $grid[$sr][$sc] = $att;
            $grid[$baitStartR][$baitStartC] = $att;
            $grid[$jumperR][$jumperC] = $def;
            $grid[$victim2R][$victim2C] = $def;
        } elseif ($mode === 2) {
            $fr = random_int(1, 3);
            $fc = random_int(1, 3);
            $dc = $fc <= 2 ? 1 : -1;
            $dr = $fr <= 2 ? 1 : -1;
            $kingStartR = $fr;
            $kingStartC = $fc - $dc;
            $v1R = $fr;
            $v1C = $fc + $dc;
            $l1R = $fr;
            $l1C = $fc + 2 * $dc;
            $v2R = $fr + $dr;
            $v2C = $fc;
            $l2R = $fr + 2 * $dr;
            $l2C = $fc;

            foreach ([[$kingStartR, $kingStartC], [$fr, $fc], [$v1R, $v1C], [$l1R, $l1C], [$v2R, $v2C], [$l2R, $l2C]] as [$rr, $cc]) {
                if ($rr < 0 || $rr > 4 || $cc < 0 || $cc > 4) {
                    return null;
                }
            }

            $grid[$kingStartR][$kingStartC] = strtoupper($att);
            $grid[$v1R][$v1C] = $def;
            $grid[$v2R][$v2C] = $def;
        } else {
            $promoRow = $color === 'black' ? 4 : 0;
            $preRow = $promoRow - $fwd;
            $c = random_int(0, 4);
            $dc = $c <= 2 ? 1 : -1;
            $vR = $promoRow;
            $vC = $c + $dc;
            $lC = $c + 2 * $dc;
            if ($lC < 0 || $lC > 4) {
                return null;
            }
            $grid[$preRow][$c] = $att;
            $grid[$vR][$vC] = $def;
        }

        for ($i = 0; $i < 2; $i++) {
            $er = random_int(1, 3);
            $ec = random_int(0, 4);
            if ($grid[$er][$ec] === '.') {
                $grid[$er][$ec] = $i === 0 ? $att : $def;
            }
        }

        return $this->gridToBoard($grid);
    }

    private function synthesizeCombo(string $color, string $want): ?array
    {
        $grid = array_fill(0, 5, array_fill(0, 5, '.'));
        $attChar = $color === 'black' ? 'b' : 'w';
        $defChar = $color === 'black' ? 'w' : 'b';

        $isKing = $want === 'king' || ($want === 'boss' && random_int(0, 3) === 0);
        if ($isKing) {
            $attChar = strtoupper($attChar);
        }

        $steps = match ($want) {
            'easy2', 'trap2' => 2,
            'promo'          => random_int(2, 4),
            'triple'         => 3,
            'king'           => random_int(2, 4),
            'boss'           => random_int(4, 5),
            default          => 2,
        };

        $r = random_int(0, 4);
        $c = random_int(0, 4);
        if ($want === 'promo') {
            $r = $color === 'black' ? random_int(0, 2) : random_int(2, 4);
        }

        $startR = $r;
        $startC = $c;
        $grid[$r][$c] = $attChar;
        $visited = ["$r,$c" => true];
        $promoted = $isKing;

        for ($step = 0; $step < $steps; $step++) {
            $dirs = $this->dirsFor($color, $promoted);
            shuffle($dirs);
            $moved = false;

            foreach ($dirs as [$dr, $dc]) {
                $maxSlide = $promoted ? random_int(1, 2) : 1;
                $er = $r + $dr * $maxSlide;
                $ec = $c + $dc * $maxSlide;
                $lr = $er + $dr;
                $lc = $ec + $dc;

                if ($lr < 0 || $lr > 4 || $lc < 0 || $lc > 4) {
                    continue;
                }

                $clear = true;
                for ($k = 1; $k < $maxSlide; $k++) {
                    if ($grid[$r + $dr * $k][$c + $dc * $k] !== '.') {
                        $clear = false;
                        break;
                    }
                }
                if (! $clear || $grid[$er][$ec] !== '.' || $grid[$lr][$lc] !== '.' || isset($visited["$lr,$lc"])) {
                    continue;
                }

                $grid[$er][$ec] = $defChar;
                $visited["$er,$ec"] = true;
                $visited["$lr,$lc"] = true;
                $r = $lr;
                $c = $lc;

                if (! $promoted && (($color === 'black' && $r === 4) || ($color === 'white' && $r === 0))) {
                    $promoted = true;
                }
                $moved = true;
                break;
            }

            if (! $moved) {
                break;
            }
        }

        $decoyTag = 'none';
        if (in_array($want, ['trap2', 'triple'], true)) {
            $cells = [];
            for ($rr = 0; $rr < 5; $rr++) {
                for ($cc = 0; $cc < 5; $cc++) {
                    $cells[] = [$rr, $cc];
                }
            }
            shuffle($cells);
            $pawnDirs = $this->dirsFor($color, false);
            shuffle($pawnDirs);

            foreach ($cells as [$dr0, $dc0]) {
                if ($grid[$dr0][$dc0] !== '.' || isset($visited["$dr0,$dc0"])) {
                    continue;
                }
                foreach ($pawnDirs as [$ddr, $ddc]) {
                    $er = $dr0 + $ddr;
                    $ec = $dc0 + $ddc;
                    $lr = $er + $ddr;
                    $lc = $ec + $ddc;
                    if ($lr < 0 || $lr > 4 || $lc < 0 || $lc > 4) {
                        continue;
                    }
                    if ($grid[$er][$ec] === '.' && $grid[$lr][$lc] === '.' && ! isset($visited["$er,$ec"]) && ! isset($visited["$lr,$lc"])) {
                        $grid[$dr0][$dc0] = strtolower($attChar);
                        $grid[$er][$ec] = $defChar;
                        $visited["$dr0,$dc0"] = true;
                        $visited["$er,$ec"] = true;
                        $visited["$lr,$lc"] = true;
                        $decoyTag = "$dr0,$dc0>$lr,$lc";
                        break 2;
                    }
                }
            }
        }

        $extras = $want === 'easy2' ? 1 : random_int(1, 2);
        for ($i = 0; $i < $extras; $i++) {
            $er = random_int(1, 3);
            $ec = random_int(0, 4);
            if ($grid[$er][$ec] === '.' && ! isset($visited["$er,$ec"])) {
                $grid[$er][$ec] = random_int(0, 1) === 0 ? strtolower($attChar) : $defChar;
            }
        }

        $grid[$startR][$startC] = $attChar;

        return [$this->gridToBoard($grid), $decoyTag];
    }

    private function gridToBoard(array $grid): array
    {
        $n = ['B' => 0, 'W' => 0];
        $board = [];
        foreach ($grid as $row) {
            $bRow = [];
            foreach ($row as $ch) {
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

    private function dirsFor(string $color, bool $isKing): array
    {
        if ($isKing) {
            return [[-1, 0], [1, 0], [0, -1], [0, 1]];
        }

        return $color === 'black'
            ? [[1, 0], [0, -1], [0, 1]]
            : [[-1, 0], [0, -1], [0, 1]];
    }
}
