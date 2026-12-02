<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use App\Models\Puzzle;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PuzzleService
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

    public function today(): string
    {
        return Carbon::now('Africa/Dakar')->toDateString();
    }

    /** Force la promotion en Dame sur la dernière rangée adverse ou lorsqu'il ne reste qu'une pièce. */
    public function normalizeBoard(array $rows): array
    {
        $counts = ['black' => 0, 'white' => 0];

        foreach ($rows as $r => $row) {
            foreach ($row as $c => $cell) {
                if (! $cell) {
                    continue;
                }
                $col = $cell['color'] ?? '';
                if (isset($counts[$col])) {
                    $counts[$col]++;
                }
                if (($col === 'black' && (int) $r === 4) || ($col === 'white' && (int) $r === 0)) {
                    $rows[$r][$c]['type'] = 'king';
                }
            }
        }

        foreach (['black', 'white'] as $col) {
            if ($counts[$col] === 1) {
                foreach ($rows as $r => $row) {
                    foreach ($row as $c => $cell) {
                        if ($cell && ($cell['color'] ?? '') === $col) {
                            $rows[$r][$c]['type'] = 'king';
                        }
                    }
                }
            }
        }

        return $rows;
    }

    public function state(array $rows, PieceColor $color): GameState
    {
        $rows = $this->normalizeBoard($rows);

        return new GameState(app(GameSessionMapper::class)->boardFromArray($rows), $color, GameStatus::ACTIVE);
    }

    public function max(GameState $s): int
    {
        return $this->bestLine($s, null)['count'];
    }

    public function analyze(GameState $s): array
    {
        return $this->bestLine($s, null);
    }

    /**
     * Score numérique de difficulté (100 = plus facile -> 950 = plus difficile)
     * pour ordonner silencieusement le parcours sans afficher d'étiquette de niveau.
     */
    public function difficultyScore(Puzzle $p): int
    {
        $kind = $p->kind ?? 'combo';
        $state = $this->state($p->board, PieceColor::from($p->color));
        $pieces = 0;
        foreach ($p->board as $row) {
            foreach ($row as $cell) {
                if ($cell) {
                    $pieces++;
                }
            }
        }

        if ($kind === 'tactic') {
            $sol = is_string($p->solution) ? (json_decode($p->solution, true) ?: []) : ($p->solution ?? []);
            $motif = $sol['motif'] ?? 'tactic_move';
            $hasReply = ! empty($sol['reply_steps']);

            if (! $hasReply) {
                return 140 + $pieces * 7;
            }

            return match ($motif) {
                'promo_tactic' => 170 + $pieces * 7,
                'fork'         => 265 + $pieces * 8,
                'sacrifice'    => 395 + $pieces * 8,
                default        => 320 + $pieces * 8,
            };
        }

        $info = $this->analyze($state);
        $goal = max(2, (int) $p->goal);

        if ($goal >= 5) {
            return 840 + $goal * 15 + $pieces * 5;
        }
        if ($goal === 4) {
            return 690 + ($info['promoted_mid'] ? 40 : 0) + $pieces * 5;
        }
        if ($info['promoted_mid']) {
            return 580 + $goal * 20 + $pieces * 5;
        }
        if ($goal === 3) {
            return 345 + ($info['with_king'] ? 40 : 0) + (($info['options'] ?? 1) >= 2 ? 25 : 0) + $pieces * 6;
        }
        if ($info['with_king']) {
            return 225 + $pieces * 6;
        }
        if (($info['options'] ?? 1) >= 2) {
            return 180 + $pieces * 6;
        }

        return 110 + $pieces * 6;
    }

    /**
     * Empreintes invariantes par symétrie horizontale, inversion verticale + couleurs,
     * et translation/décalage sur le plateau ('full' et 'trim').
     */
    public function symmetryKeys(array $boardRows, string $color): array
    {
        $boardRows = $this->normalizeBoard($boardRows);
        $grid = [];
        foreach ($boardRows as $row) {
            $grid[] = array_map(function ($cell) {
                if (! $cell) {
                    return '.';
                }
                $c = ($cell['color'] ?? '') === 'black' ? 'b' : 'w';

                return ($cell['type'] ?? 'normal') === 'king' ? strtoupper($c) : $c;
            }, $row);
        }

        $oppColor = $color === 'black' ? 'white' : 'black';
        $swapChar = fn ($ch) => match ($ch) {
            'b' => 'w', 'w' => 'b', 'B' => 'W', 'W' => 'B', default => '.',
        };

        $vGrid = array_reverse(array_map(fn ($r) => array_map($swapChar, $r), $grid));
        $variants = [
            [$color, $grid],
            [$color, array_map('array_reverse', $grid)],
            [$oppColor, $vGrid],
            [$oppColor, array_map('array_reverse', $vGrid)],
        ];

        $fullKeys = [];
        $trimKeys = [];
        foreach ($variants as [$col, $g]) {
            $fullKeys[] = $col . ':' . implode('/', array_map(fn ($r) => implode('', $r), $g));
            $trimKeys[] = $col . ':' . $this->trimGrid($g);
        }

        sort($fullKeys);
        sort($trimKeys);

        return ['full' => $fullKeys[0], 'trim' => $trimKeys[0]];
    }

    private function trimGrid(array $grid): string
    {
        $minR = 5;
        $maxR = -1;
        $minC = 5;
        $maxC = -1;

        for ($r = 0; $r < 5; $r++) {
            for ($c = 0; $c < 5; $c++) {
                if ($grid[$r][$c] !== '.') {
                    $minR = min($minR, $r);
                    $maxR = max($maxR, $r);
                    $minC = min($minC, $c);
                    $maxC = max($maxC, $c);
                }
            }
        }

        if ($maxR < $minR) {
            return '';
        }

        $out = [];
        for ($r = $minR; $r <= $maxR; $r++) {
            $line = '';
            for ($c = $minC; $c <= $maxC; $c++) {
                $line .= $grid[$r][$c];
            }
            $out[] = $line;
        }

        return implode('/', $out);
    }

    public function canonicalSignature(array $boardRows, string $color): string
    {
        return $this->symmetryKeys($boardRows, $color)['full'];
    }

    public function verify(Puzzle $p, array $moves): int
    {
        $color = PieceColor::from($p->color);
        $s = $this->state($p->board, $color);

        if (($p->kind ?? 'combo') === 'tactic') {
            return $this->verifyTactic($p, $s, $moves);
        }

        $n = 0;
        $active = null;

        foreach (array_slice($moves, 0, 15) as $m) {
            $from = new Position((int) ($m['from']['row'] ?? -1), (int) ($m['from']['col'] ?? -1));
            $to = new Position((int) ($m['to']['row'] ?? -1), (int) ($m['to']['col'] ?? -1));

            if (! $from->isInsideBoard() || ! $to->isInsideBoard()) {
                throw new DomainException('Coup hors du plateau.');
            }

            $mv = new Move($from, $to);
            $opt = $this->captures->findOption($s, $mv);
            $piece = $this->board->getPieceAt($s, $from);

            if ($opt === null || $piece === null || $piece->color !== $s->currentPlayer) {
                throw new DomainException('Coup illégal.');
            }
            if ($active !== null && $opt->pieceId !== $active) {
                throw new DomainException('Il faut continuer avec le même pion.');
            }

            $this->captures->executeCapture($s, $mv);
            $this->promotion->afterAction($s, $opt->pieceId);
            $active = $opt->pieceId;
            $n++;
        }

        return $n;
    }

    private function verifyTactic(Puzzle $p, GameState $s, array $moves): int
    {
        $me = PieceColor::from($p->color);
        $sol = is_string($p->solution) ? (json_decode($p->solution, true) ?: []) : ($p->solution ?? []);
        $targetScore = (int) ($sol['target_score'] ?? 180);

        $active = null;
        $playerTurns = 0;

        foreach (array_slice($moves, 0, 24) as $m) {
            $from = new Position((int) ($m['from']['row'] ?? -1), (int) ($m['from']['col'] ?? -1));
            $to = new Position((int) ($m['to']['row'] ?? -1), (int) ($m['to']['col'] ?? -1));

            if (! $from->isInsideBoard() || ! $to->isInsideBoard()) {
                throw new DomainException('Coup hors du plateau.');
            }

            $piece = $this->board->getPieceAt($s, $from);
            if ($piece === null || $piece->color !== $s->currentPlayer) {
                throw new DomainException('Coup illégal.');
            }

            $mv = new Move($from, $to);
            $opt = $this->captures->findOption($s, $mv);

            if ($opt !== null) {
                if ($active !== null && $opt->pieceId !== $active) {
                    throw new DomainException('Poursuivez la prise avec la même pièce.');
                }
                $this->captures->executeCapture($s, $mv);
                $this->promotion->afterAction($s, $opt->pieceId);
                $active = $opt->pieceId;

                $pos = $this->board->findPiecePosition($s, $opt->pieceId);
                $more = $pos ? $this->captures->getAvailableCaptures($s, $pos) : [];
                if (empty($more)) {
                    if ($s->currentPlayer === $me) {
                        $playerTurns++;
                    }
                    $active = null;
                    $s->currentPlayer = $s->currentPlayer->opponent();
                }
            } else {
                if ($active !== null) {
                    throw new DomainException('Une rafale doit être terminée.');
                }
                if ($s->currentPlayer === $me && ! empty($this->surplace->findEligiblePieces($s, $me))) {
                    throw new DomainException('Prise obligatoire manquée (surplace).');
                }
                $legal = false;
                foreach ($this->moves->getMoves($s, $from) as $cand) {
                    if ($cand->equals($to)) {
                        $legal = true;
                        break;
                    }
                }
                if (! $legal) {
                    throw new DomainException('Déplacement illégal.');
                }

                $moved = clone $piece;
                $s->board[$to->row][$to->col] = $moved;
                $s->board[$from->row][$from->col] = null;
                $this->promotion->afterAction($s, $moved->id);

                if ($s->currentPlayer === $me) {
                    $playerTurns++;
                }
                $s->currentPlayer = $s->currentPlayer->opponent();
            }
        }

        $finalScore = $this->evalBoard($s, $me);
        $oppCount = $this->countPieces($s, $me->opponent());
        $oppStuck = $s->currentPlayer === $me->opponent() && ! $this->hasAnyLegalMove($s);
        $solved = $oppCount === 0
            || ($oppStuck && $playerTurns >= 1 && $finalScore >= $targetScore - 35)
            || ($playerTurns >= 2 && $finalScore >= $targetScore - 35);

        return $solved ? (int) $p->goal : 0;
    }

    public function store(
        array $boardRows,
        string $color,
        int $goal,
        ?string $title,
        ?int $gameId = null,
        string $kind = 'combo',
        ?array $solution = null
    ): bool {
        $boardRows = $this->normalizeBoard($boardRows);
        $canon = $this->canonicalSignature($boardRows, $color);
        $hash = md5($kind . ':' . $canon);

        return DB::table('puzzles')->insertOrIgnore([
            'title'          => $title,
            'board'          => json_encode($boardRows),
            'color'          => $color,
            'kind'           => $kind,
            'goal'           => $goal,
            'solution'       => $solution ? json_encode($solution) : null,
            'source_game_id' => $gameId,
            'hash'           => $hash,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]) > 0;
    }

    public function dailyFor(string $day): ?Puzzle
    {
        $ids = Puzzle::query()->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return null;
        }

        return Puzzle::find($ids[crc32($day) % $ids->count()]);
    }

    public function streak(User $u): int
    {
        $days = DB::table('daily_solves')->where('user_id', $u->id)->pluck('day')
            ->map(fn ($d) => substr((string) $d, 0, 10))->flip();
        $cursor = Carbon::now('Africa/Dakar')->startOfDay();

        if (! $days->has($cursor->toDateString())) {
            $cursor->subDay();
        }

        $n = 0;
        while ($days->has($cursor->toDateString())) {
            $n++;
            $cursor->subDay();
        }

        return $n;
    }

    private function bestLine(GameState $s, ?string $active): array
    {
        $opts = [];
        if ($active !== null) {
            $pos = $this->board->findPiecePosition($s, $active);
            $opts = $pos ? $this->captures->getAvailableCaptures($s, $pos) : [];
        } else {
            foreach ($this->captures->findCapturingPieces($s, $s->currentPlayer) as $list) {
                foreach ($list as $o) {
                    $opts[] = $o;
                }
            }
        }

        $best = [
            'count'        => 0,
            'promoted'     => false,
            'promoted_mid' => false,
            'with_king'    => false,
            'options'      => count($opts),
        ];

        foreach ($opts as $o) {
            $c = $this->cloneState($s);
            $before = $this->board->getPieceAt($c, $o->from);
            $wasKing = $before && $before->type === PieceType::KING;

            $this->captures->executeCapture($c, $o->toMove());
            $this->promotion->afterAction($c, $o->pieceId);

            $afterPos = $this->board->findPiecePosition($c, $o->pieceId);
            $after = $afterPos ? $this->board->getPieceAt($c, $afterPos) : null;
            $promotedNow = ! $wasKing && $after && $after->type === PieceType::KING;

            $sub = $this->bestLine($c, $o->pieceId);
            $total = 1 + $sub['count'];

            if ($total > $best['count']) {
                $best = [
                    'count'        => $total,
                    'promoted'     => $promotedNow || $sub['promoted'],
                    'promoted_mid' => ($promotedNow && $sub['count'] > 0) || $sub['promoted_mid'],
                    'with_king'    => $wasKing || $sub['with_king'],
                    'options'      => count($opts),
                ];
            }
        }

        return $best;
    }

    private function hasAnyLegalMove(GameState $s): bool
    {
        if (! empty($this->captures->findCapturingPieces($s, $s->currentPlayer))) {
            return true;
        }

        return ! empty($this->moves->getAllMoves($s, $s->currentPlayer));
    }

    private function evalBoard(GameState $s, PieceColor $me): int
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
