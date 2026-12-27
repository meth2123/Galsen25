<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\Piece;
use App\DTOs\Game\Position;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;

/**
 * Moteur de recherche tactique Alpha-Beta Minimax (4 demi-coups) et générateur par auto-jeu
 * pour les règles exactes de GALSEN 25 (5x5 orthogonal, dames glissantes, surplace).
 */
class TacticalSolverService
{
    private BoardManager $board;
    private CaptureService $captures;
    private PromotionService $promotion;
    private MovementGenerator $moves;
    private SurplaceService $surplace;

    public function __construct()
    {
        $this->board = new BoardManager();
        $this->captures = new CaptureService($this->board);
        $this->promotion = new PromotionService($this->board);
        $this->moves = new MovementGenerator($this->board);
        $this->surplace = new SurplaceService($this->board, $this->captures);
    }

    /**
     * Analyse une position à profondeur 4 (Joueur -> Ordi -> Joueur -> Ordi).
     * Retourne null si la position n'a pas de solution tactique unique et décisive.
     */
    public function extractPuzzle(GameState $s): ?array
    {
        $me = $s->currentPlayer;
        $opp = $me->opponent();

        if ($this->countPieces($s, $me) < 2 || $this->countPieces($s, $opp) < 2) {
            return null;
        }

        $turns = $this->enumerateTurns($s, true);
        // Il faut au moins 3 choix légaux pour que le puzzle demande une vraie réflexion
        if (count($turns) < 3) {
            return null;
        }

        $baseEval = $this->evaluate($s, $me);
        // Ignore les positions déjà gagnées d'avance (+350 pts)
        if ($baseEval > 320 || $baseEval < -380) {
            return null;
        }

        $scored = [];
        foreach ($turns as $t) {
            $val = $this->alphaBeta($t['state'], 3, -100000, 100000, false, $me);
            $scored[] = ['turn' => $t, 'score' => $val];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $best = $scored[0];
        $second = $scored[1];

        // Exige un gain net (>= +210 pts) ET une solution unique (écart >= 165 pts avec le 2e coup)
        $gain = $best['score'] - $baseEval;
        $margin = $best['score'] - $second['score'];

        if ($best['score'] < 180 || $gain < 200 || $margin < 165) {
            return null;
        }

        $firstTurn = $best['turn'];
        $oppStillAlive = $this->countPieces($firstTurn['state'], $opp) > 0;
        $oppHasMoves = $oppStillAlive && ! empty($this->enumerateTurns($firstTurn['state'], true));

        // Détermine s'il s'agit d'une rafale décisive en 1 tour ou d'un scénario tactique avec riposte de l'ordi
        $isMultiTurn = $oppStillAlive && $oppHasMoves && $firstTurn['captures'] < 2;

        if (! $isMultiTurn && $firstTurn['captures'] < 2) {
            // Un coup silencieux qui étouffe directement l'adversaire compte comme scénario tactique
            $isMultiTurn = true;
        }

        // Récupère la meilleure défense adverse pour mesurer la profondeur réelle du scénario
        $bestReply = null;
        if ($oppHasMoves) {
            $oppTurns = $this->enumerateTurns($firstTurn['state'], true);
            $minVal = 100000;
            foreach ($oppTurns as $ot) {
                $v = $this->alphaBeta($ot['state'], 2, -100000, 100000, true, $me);
                if ($v < $minVal) {
                    $minVal = $v;
                    $bestReply = $ot;
                }
            }
        }

        $motif = match (true) {
            ! $isMultiTurn                                    => 'combo',
            ! $oppHasMoves                                    => 'zugzwang',
            $firstTurn['promoted']                            => 'promo_tactic',
            $bestReply !== null && $bestReply['captures'] > 0 => 'sacrifice',
            $firstTurn['threats'] >= 2                        => 'fork',
            default                                           => 'tactic_move',
        };

        return [
            'kind'         => $isMultiTurn ? 'tactic' : 'combo',
            'motif'        => $motif,
            'goal'         => $isMultiTurn ? 2 : max(2, $firstTurn['captures']),
            'target_score' => $best['score'],
            'gain'         => $gain,
            'margin'       => $margin,
            'first_steps'  => $firstTurn['steps'],
            'reply_steps'  => $bestReply ? $bestReply['steps'] : [],
        ];
    }

    /** Simule une partie complète variée et renvoie des états intermédiaires intéressants. */
    public function playSimulatedGame(): array
    {
        $s = $this->initialState();
        $snapshots = [];
        $seenInGame = [];

        for ($ply = 0; $ply < 48; $ply++) {
            $bCount = $this->countPieces($s, PieceColor::BLACK);
            $wCount = $this->countPieces($s, PieceColor::WHITE);
            if ($bCount === 0 || $wCount === 0) {
                break;
            }
            if ($bCount === 1 && $wCount === 1 && empty($this->captures->findCapturingPieces($s, $s->currentPlayer))) {
                break;
            }

            $turns = $this->enumerateTurns($s, true);
            if (empty($turns)) {
                break;
            }

            $totalPieces = $bCount + $wCount;
            // Capture des positions riches (entre 4 et 14 pièces) à partir du 4e coup
            if ($ply >= 4 && $totalPieces >= 4 && $totalPieces <= 14) {
                $hash = $this->quickHash($s);
                if (! isset($seenInGame[$hash])) {
                    $seenInGame[$hash] = true;
                    $snapshots[] = $this->cloneState($s);
                }
            }

            // Politique mixte : 65% tactique (profondeur 2) + 35% exploration aléatoire pour diversifier les parties
            if (count($turns) === 1 || random_int(1, 100) <= 35) {
                $chosen = $turns[array_rand($turns)];
            } else {
                $me = $s->currentPlayer;
                $bestTurn = $turns[0];
                $bestVal = -100000;
                foreach ($turns as $t) {
                    $v = $this->alphaBeta($t['state'], 1, -100000, 100000, false, $me) + random_int(-35, 35);
                    if ($v > $bestVal) {
                        $bestVal = $v;
                        $bestTurn = $t;
                    }
                }
                $chosen = $bestTurn;
            }

            $s = $chosen['state'];
        }

        return $snapshots;
    }

    public function alphaBeta(GameState $s, int $depth, int $alpha, int $beta, bool $maximizing, PieceColor $me): int
    {
        $myPieces = $this->countPieces($s, $me);
        $oppPieces = $this->countPieces($s, $me->opponent());

        if ($oppPieces === 0) {
            return 5000 + $depth * 100;
        }
        if ($myPieces === 0) {
            return -5000 - $depth * 100;
        }
        if ($depth <= 0) {
            return $this->evaluate($s, $me);
        }

        $turns = $this->enumerateTurns($s, true);
        if (empty($turns)) {
            return $maximizing ? (-4000 - $depth * 50) : (4000 + $depth * 50);
        }

        if ($maximizing) {
            $val = -100000;
            foreach ($turns as $t) {
                $val = max($val, $this->alphaBeta($t['state'], $depth - 1, $alpha, $beta, false, $me));
                $alpha = max($alpha, $val);
                if ($beta <= $alpha) {
                    break;
                }
            }

            return $val;
        }

        $val = 100000;
        foreach ($turns as $t) {
            $val = min($val, $this->alphaBeta($t['state'], $depth - 1, $alpha, $beta, true, $me));
            $beta = min($beta, $val);
            if ($beta <= $alpha) {
                break;
            }
        }

        return $val;
    }

    /** Énumère tous les tours complets légaux (sans faute de surplace), ordonnés pour le pruning Alpha-Beta. */
    public function enumerateTurns(GameState $s, bool $strictNoSurplace = true): array
    {
        $player = $s->currentPlayer;
        $capMap = $this->captures->findCapturingPieces($s, $player);
        $turns = [];

        if (! empty($capMap)) {
            foreach ($capMap as $list) {
                foreach ($list as $opt) {
                    $c = $this->cloneState($s);
                    $before = $this->board->getPieceAt($c, $opt->from);
                    $wasKing = $before && $before->type === PieceType::KING;

                    $this->captures->executeCapture($c, $opt->toMove());
                    $this->promotion->afterAction($c, $opt->pieceId);
                    $this->applyLastPieceRule($c);

                    $afterPos = $this->board->findPiecePosition($c, $opt->pieceId);
                    $after = $afterPos ? $this->board->getPieceAt($c, $afterPos) : null;
                    $prom = ! $wasKing && $after && $after->type === PieceType::KING;

                    $step = ['from' => [$opt->from->row, $opt->from->col], 'to' => [$opt->to->row, $opt->to->col]];
                    $this->expandCaptureTurn($c, $opt->pieceId, [$step], 1, $prom, $turns);
                }
            }

            usort($turns, fn ($a, $b) => $b['captures'] <=> $a['captures']);

            return $turns;
        }

        foreach ($this->moves->getAllMoves($s, $player) as [$from, $to]) {
            $c = $this->cloneState($s);
            $piece = $this->board->getPieceAt($c, $from);
            if (! $piece) {
                continue;
            }
            $wasKing = $piece->type === PieceType::KING;
            $c->board[$to->row][$to->col] = $piece;
            $c->board[$from->row][$from->col] = null;
            $this->promotion->afterAction($c, $piece->id);
            $this->applyLastPieceRule($c);

            $after = $this->board->getPieceAt($c, $to);
            $prom = ! $wasKing && $after && $after->type === PieceType::KING;
            $c->currentPlayer = $player->opponent();
            $threats = count($this->captures->findCapturingPieces($c, $player));

            $turns[] = [
                'state'    => $c,
                'captures' => 0,
                'promoted' => $prom,
                'threats'  => $threats,
                'steps'    => [['from' => [$from->row, $from->col], 'to' => [$to->row, $to->col]]],
            ];
        }

        usort($turns, fn ($a, $b) => (($b['promoted'] ? 10 : 0) + $b['threats']) <=> (($a['promoted'] ? 10 : 0) + $a['threats']));

        return $turns;
    }

    private function expandCaptureTurn(GameState $s, string $pieceId, array $steps, int $count, bool $prom, array &$out): void
    {
        $pos = $this->board->findPiecePosition($s, $pieceId);
        $nextOpts = $pos ? $this->captures->getAvailableCaptures($s, $pos) : [];

        if (empty($nextOpts)) {
            $fin = $this->cloneState($s);
            $fin->currentPlayer = $s->currentPlayer->opponent();
            $out[] = [
                'state'    => $fin,
                'captures' => $count,
                'promoted' => $prom,
                'threats'  => 0,
                'steps'    => $steps,
            ];

            return;
        }

        foreach ($nextOpts as $opt) {
            $c = $this->cloneState($s);
            $before = $this->board->getPieceAt($c, $opt->from);
            $wasKing = $before && $before->type === PieceType::KING;

            $this->captures->executeCapture($c, $opt->toMove());
            $this->promotion->afterAction($c, $pieceId);
            $this->applyLastPieceRule($c);

            $afterPos = $this->board->findPiecePosition($c, $pieceId);
            $after = $afterPos ? $this->board->getPieceAt($c, $afterPos) : null;
            $promNow = $prom || (! $wasKing && $after && $after->type === PieceType::KING);

            $nextSteps = $steps;
            $nextSteps[] = ['from' => [$opt->from->row, $opt->from->col], 'to' => [$opt->to->row, $opt->to->col]];
            $this->expandCaptureTurn($c, $pieceId, $nextSteps, $count + 1, $promNow, $out);
        }
    }

    public function evaluate(GameState $s, PieceColor $me): int
    {
        $myScore = 0;
        $oppScore = 0;

        foreach ($s->board as $r => $row) {
            foreach ($row as $c => $p) {
                if (! $p) {
                    continue;
                }
                if ($p->type === PieceType::KING) {
                    $val = 260 + (($r >= 1 && $r <= 3 && $c >= 1 && $c <= 3) ? 15 : 0);
                } else {
                    $adv = $p->color === PieceColor::BLACK ? $r : (4 - $r);
                    $center = ($c >= 1 && $c <= 3) ? 6 : 0;
                    $val = 100 + $adv * 12 + $center;
                }

                if ($p->color === $me) {
                    $myScore += $val;
                } else {
                    $oppScore += $val;
                }
            }
        }

        if ($oppScore === 0) {
            return 5000;
        }
        if ($myScore === 0) {
            return -5000;
        }

        return $myScore - $oppScore;
    }

    public function stateToRows(GameState $s): array
    {
        $rows = [];
        foreach ($s->board as $r => $row) {
            $bRow = [];
            foreach ($row as $c => $p) {
                if (! $p) {
                    $bRow[] = null;
                    continue;
                }
                $bRow[] = [
                    'id'    => $p->id,
                    'color' => $p->color->value,
                    'type'  => $p->type->value,
                ];
            }
            $rows[] = $bRow;
        }

        return $rows;
    }

    private function initialState(): GameState
    {
        $layout = ['BBBBB', 'BBBBB', 'BB.WW', 'WWWWW', 'WWWWW'];
        $n = ['B' => 0, 'W' => 0];
        $rows = [];

        foreach ($layout as $line) {
            $r = [];
            foreach (str_split($line) as $ch) {
                if ($ch === '.') {
                    $r[] = null;
                    continue;
                }
                $n[$ch]++;
                $r[] = [
                    'id'    => $ch . $n[$ch],
                    'color' => $ch === 'B' ? 'black' : 'white',
                    'type'  => 'normal',
                ];
            }
            $rows[] = $r;
        }

        $startColor = random_int(0, 1) === 0 ? PieceColor::BLACK : PieceColor::WHITE;

        return new GameState(app(GameSessionMapper::class)->boardFromArray($rows), $startColor, GameStatus::ACTIVE);
    }

    private function applyLastPieceRule(GameState $s): void
    {
        foreach ([PieceColor::BLACK, PieceColor::WHITE] as $col) {
            if ($this->countPieces($s, $col) === 1) {
                foreach ($s->board as $r => $row) {
                    foreach ($row as $c => $p) {
                        if ($p && $p->color === $col && $p->type !== PieceType::KING) {
                            $s->board[$r][$c] = new Piece($p->id, $p->color, PieceType::KING);
                        }
                    }
                }
            }
        }
    }

    private function countPieces(GameState $s, PieceColor $color): int
    {
        $n = 0;
        foreach ($s->board as $row) {
            foreach ($row as $p) {
                if ($p && $p->color === $color) {
                    $n++;
                }
            }
        }

        return $n;
    }

    private function quickHash(GameState $s): string
    {
        $out = $s->currentPlayer->value . ':';
        foreach ($s->board as $row) {
            foreach ($row as $p) {
                if (! $p) {
                    $out .= '.';
                } else {
                    $c = $p->color === PieceColor::BLACK ? 'b' : 'w';
                    $out .= $p->type === PieceType::KING ? strtoupper($c) : $c;
                }
            }
        }

        return $out;
    }

    private function cloneState(GameState $s): GameState
    {
        $c = clone $s;
        $b = [];
        foreach ($s->board as $r => $row) {
            $b[$r] = [];
            foreach ($row as $col => $p) {
                $b[$r][$col] = $p ? clone $p : null;
            }
        }
        $c->board = $b;

        return $c;
    }
}
