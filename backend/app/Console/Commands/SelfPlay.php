<?php

namespace App\Console\Commands;

use App\DTOs\Game\GameSession;
use App\DTOs\Game\GameState;
use App\Enums\Game\AiDifficulty;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Services\AI\AiPlayer;
use App\Services\Game\GameEngine;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\PuzzleService;
use Illuminate\Console\Command;
use Throwable;

class SelfPlay extends Command
{
    protected $signature = 'galsen:selfplay {--games=20} {--black=advanced} {--white=advanced} {--budget=60} {--max-actions=600} {--mix} {--puzzles}';
    protected $description = 'Parties IA contre IA : vérifie les invariants du moteur et (option) extrait des puzzles.';

    private const MIX = [['beginner', 'expert'], ['intermediate', 'advanced'], ['advanced', 'advanced'], ['expert', 'advanced'], ['expert', 'expert'], ['beginner', 'beginner']];

    public function handle(): int
    {
        $svc = new PuzzleService();
        $mapper = app(GameSessionMapper::class);
        $n = max(1, (int) $this->option('games'));
        $tot = ['finished' => 0, 'long' => 0, 'actions' => 0, 'captures' => 0, 'maxChain' => 0, 'promotions' => 0, 'windows' => 0, 'claims' => 0, 'puzzles' => 0];
        $wins = ['black' => 0, 'white' => 0, 'nul' => 0];
        $reasons = [];
        $problems = [];

        for ($i = 1; $i <= $n; $i++) {
            [$b, $w] = $this->option('mix') ? self::MIX[($i - 1) % count(self::MIX)] : [$this->option('black'), $this->option('white')];
            $g = $this->play($i, $b, $w, $svc, $mapper);

            $tot['actions'] += $g['actions'];
            foreach (['captures', 'promotions', 'windows', 'claims', 'puzzles'] as $k) {
                $tot[$k] += $g['stats'][$k];
            }
            $tot['maxChain'] = max($tot['maxChain'], $g['stats']['maxChain']);

            if ($g['finished']) {
                $tot['finished']++;
                $wins[$g['winner'] ?? 'nul']++;
                $reasons[$g['reason']] = ($reasons[$g['reason']] ?? 0) + 1;
            } elseif (! $g['issues']) {
                $tot['long']++;
            }

            if ($g['issues']) {
                $problems[] = $g;
            }

            $this->line(sprintf('#%d %s/%s : %d actions, %s%s', $i, $b, $w, $g['actions'],
                $g['finished'] ? ($g['winner'] ?? 'nul') . ' (' . $g['reason'] . ')' : 'non terminée',
                $g['issues'] ? ' ⚠ ' . $g['issues'][0] : ''));
        }

        $this->newLine();
        $this->table(['Mesure', 'Valeur'], [
            ['Parties terminées', $tot['finished'] . ' / ' . $n],
            ['Parties trop longues (limite atteinte)', $tot['long']],
            ['Victoires noirs / blancs / nuls', $wins['black'] . ' / ' . $wins['white'] . ' / ' . $wins['nul']],
            ['Fins par raison', json_encode($reasons, JSON_UNESCAPED_UNICODE)],
            ['Actions jouées', $tot['actions']],
            ['Prises', $tot['captures']],
            ['Plus longue chaîne', $tot['maxChain']],
            ['Promotions', $tot['promotions']],
            ['Fenêtres de surplace ouvertes / réclamées', $tot['windows'] . ' / ' . $tot['claims']],
            ['Puzzles ajoutés', $tot['puzzles']],
            ['ANOMALIES', count($problems)],
        ]);

        if ($problems) {
            $file = storage_path('logs/selfplay-' . date('Ymd-His') . '.json');
            file_put_contents($file, json_encode($problems, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->error('Anomalies enregistrées dans ' . $file);

            return self::FAILURE;
        }

        $this->info('Aucune anomalie.');

        return self::SUCCESS;
    }

    private function play(int $no, string $bd, string $wd, PuzzleService $svc, GameSessionMapper $mapper): array
    {
        $engine = GameEngine::create();
        $session = $engine->startGame(GameMode::from('casual'), TimeControl::from('unlimited'), 0);
        $diff = ['black' => AiDifficulty::from($bd), 'white' => AiDifficulty::from($wd)];
        $ai = new AiPlayer((int) $this->option('budget'));
        $max = (int) $this->option('max-actions');
        $log = [];
        $issues = [];
        $st = ['captures' => 0, 'maxChain' => 0, 'promotions' => 0, 'windows' => 0, 'claims' => 0, 'puzzles' => 0];
        $run = 0;
        $lastPiece = null;
        $version = $session->state->version;
        $actions = 0;

        while ($session->state->status !== GameStatus::FINISHED && $actions < $max) {
            $color = $session->state->currentPlayer;

            if ($this->option('puzzles') && $st['puzzles'] < 6 && $session->state->activePieceId === null
                && $session->state->status === GameStatus::ACTIVE) {
                $st['puzzles'] += $this->mine($svc, $mapper, $session->state) ? 1 : 0;
            }

            try {
                $action = $ai->chooseAction($engine, $session, $diff[$color->value]);
                $res = $ai->execute($engine, $session, $action, 0);
            } catch (Throwable $e) {
                $issues[] = 'exception ' . get_class($e) . ' : ' . $e->getMessage();
                break;
            }

            $actions++;
            $log[] = $this->describe($action, $color);

            if (! $res->accepted) {
                $issues[] = 'action refusée par le moteur : ' . ($res->error ?? '?');
                break;
            }

            foreach ($res->events as $e) {
                $t = $e['type'] ?? '';
                if ($t === 'capture') {
                    $st['captures']++;
                    $pid = (string) ($e['piece_id'] ?? '');
                    $run = $pid === $lastPiece ? $run + 1 : 1;
                    $lastPiece = $pid;
                    $st['maxChain'] = max($st['maxChain'], $run);
                } elseif ($t === 'promotion') {
                    $st['promotions']++;
                } elseif ($t === 'surplace_window_opened') {
                    $st['windows']++;
                } elseif ($t === 'surplace_claimed') {
                    $st['claims']++;
                }
                if (in_array($t, ['move', 'surplace_claimed', 'chain_stopped'], true)) {
                    $run = 0;
                    $lastPiece = null;
                }
            }

            array_push($issues, ...$this->invariants($session, $engine));

            if ($session->state->version <= $version) {
                $issues[] = 'version non croissante';
            }
            $version = $session->state->version;

            if ($issues) {
                break;
            }
        }

        $finished = $session->state->status === GameStatus::FINISHED;

        if ($finished) {
            $r = $session->result;
            if ($r === null) {
                $issues[] = 'partie terminée sans résultat';
            } else {
                $bn = $this->count($session->state, 'black');
                $wn = $this->count($session->state, 'white');
                $reason = $r->reason->value;
                if ($reason === 'elimination' && ($bn !== 0 && $wn !== 0)) {
                    $issues[] = 'élimination déclarée alors que les deux camps ont des pions';
                }
                if ($reason === 'draw_one_each' && ($bn !== 1 || $wn !== 1)) {
                    $issues[] = 'nul « un pion chacun » incohérent';
                }
            }
        }

        return [
            'no' => $no, 'black' => $bd, 'white' => $wd, 'actions' => $actions, 'finished' => $finished,
            'winner' => $session->result?->winner?->value, 'reason' => $session->result?->reason->value,
            'issues' => $issues, 'stats' => $st, 'log' => $issues ? $log : [],
            'board' => $issues ? $mapper->boardToArray($session->state->board) : null,
        ];
    }

    private function invariants(GameSession $s, GameEngine $engine): array
    {
        $st = $s->state;
        $out = [];
        $ids = [];
        $n = ['black' => 0, 'white' => 0];

        if (count($st->board) !== 5) {
            $out[] = 'plateau : nombre de lignes invalide';
        }

        foreach ($st->board as $r => $row) {
            if (count($row) !== 5) {
                $out[] = "ligne $r invalide";
            }
            foreach ($row as $p) {
                if ($p === null) {
                    continue;
                }
                if (isset($ids[$p->id])) {
                    $out[] = "pion en double : {$p->id}";
                }
                $ids[$p->id] = true;
                $n[$p->color->value]++;
                if (($p->color === PieceColor::BLACK) !== str_starts_with($p->id, 'B')) {
                    $out[] = "identifiant incohérent : {$p->id}";
                }
                if (! $p->isKing() && $r === $p->color->promotionRow()) {
                    $out[] = "pion non promu sur la dernière rangée : {$p->id}";
                }
            }
        }

        foreach ($n as $col => $k) {
            if ($k > 12) {
                $out[] = "$col : $k pions (maximum 12)";
            }
        }

        if ($st->status === GameStatus::FINISHED) {
            return $out;
        }

        foreach ($n as $col => $k) {
            if ($k === 0) {
                $out[] = "$col n'a plus de pion mais la partie continue";
            }
            if ($k === 1) {
                foreach ($st->board as $row) {
                    foreach ($row as $p) {
                        if ($p !== null && $p->color->value === $col && ! $p->isKing()) {
                            $out[] = "dernier pion de $col non promu";
                        }
                    }
                }
            }
        }

        $legal = $engine->getLegalActions($s);

        if ($legal === []) {
            $out[] = 'aucune action légale alors que la partie continue';
        }

        if ($st->activePieceId !== null) {
            $p = $this->piece($st, $st->activePieceId);
            if ($p === null) {
                $out[] = 'pion actif introuvable';
            } elseif ($p->color !== $st->currentPlayer) {
                $out[] = 'pion actif de l’autre camp';
            }
            if (! array_filter($legal, fn ($a) => $a['type'] === 'move' && ($a['capture'] ?? false))) {
                $out[] = 'chaîne active sans prise possible';
            }
        }

        if ($st->status === GameStatus::SURPLACE_WINDOW) {
            $o = $st->surplaceOptions;
            if (! $o || empty($o['eligible'])) {
                $out[] = 'fenêtre de surplace sans pion éligible';
            } else {
                foreach ($o['eligible'] as $id) {
                    $p = $this->piece($st, $id);
                    if ($p === null) {
                        $out[] = "pion éligible introuvable : $id";
                    } elseif ($p->color->value !== $o['offender']) {
                        $out[] = "pion éligible de la mauvaise couleur : $id";
                    }
                }
                if ($st->currentPlayer->value === $o['offender']) {
                    $out[] = 'le fautif a la main pendant la fenêtre de surplace';
                }
            }
        }

        foreach ($st->positionCounts as $v) {
            if ($v >= 3) {
                $out[] = 'position répétée 3 fois sans nul';
            }
        }

        return $out;
    }

    private function piece(GameState $st, string $id)
    {
        foreach ($st->board as $row) {
            foreach ($row as $p) {
                if ($p !== null && $p->id === $id) {
                    return $p;
                }
            }
        }

        return null;
    }

    private function count(GameState $st, string $color): int
    {
        $n = 0;
        foreach ($st->board as $row) {
            foreach ($row as $p) {
                if ($p !== null && $p->color->value === $color) {
                    $n++;
                }
            }
        }

        return $n;
    }

    private function describe(array $a, PieceColor $c): string
    {
        $sq = fn ($p) => 'abcde'[$p->col] . (5 - $p->row);

        return $c->value[0] . ':' . match ($a['type']) {
            'move' => $sq($a['move']->from) . (($a['capture'] ?? false) ? 'x' : '-') . $sq($a['move']->to),
            'claim' => 'surplace ' . $a['piece_id'],
            default => 'stop',
        };
    }

    /** Puzzle non trivial : piège (la 1re prise n'est pas la meilleure), roi ou chaîne de 4+. */
    private function mine(PuzzleService $svc, GameSessionMapper $mapper, GameState $st): bool
    {
        $rows = $mapper->boardToArray($st->board);
        $flat = collect($rows)->flatten(1)->filter();
        if ($flat->where('color', 'black')->count() < 2 || $flat->where('color', 'white')->count() < 2) {
            return false;
        }

        if ($svc->mineTactic($rows, $st->currentPlayer)) {
            return true;
        }

        $lines = $svc->lines($st);
        if (! $lines) {
            return false;
        }

        $max = max(array_column($lines, 'value'));
        if ($max < 2 || $max > 6) {
            return false;
        }

        $rows = $mapper->boardToArray($st->board);
        $flat = collect($rows)->flatten(1)->filter();
        if ($flat->where('color', 'black')->count() < 2 || $flat->where('color', 'white')->count() < 2) {
            return false;
        }

        $trap = $lines[0]['value'] < $max;
        $best = collect($lines)->firstWhere('value', $max);
        $king = ($rows[$best['from']['row']][$best['from']['col']]['type'] ?? '') === 'king';

        if (! $trap && ! $king && $max < 4) {
            return false;
        }

        $color = $st->currentPlayer->value;
        if ($svc->max($svc->state($rows, PieceColor::from($color))) !== $max) {
            return false;
        }

        [$theme, $title] = $trap ? ['piege', 'Piège : la première prise n’est pas la meilleure']
            : ($king ? ['roi', 'Roi : ' . $max . ' prises'] : ['chaine', 'Chaîne de ' . $max . ' prises']);

        return $svc->store($rows, $color, $max, $title, null, $theme);
    }
}
