<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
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

    public function __construct()
    {
        $this->board = new BoardManager();
        $this->captures = new CaptureService($this->board);
        $this->promotion = new PromotionService($this->board);
    }

    public function today(): string
    {
        return Carbon::now('Africa/Dakar')->toDateString();
    }

    public function state(array $rows, PieceColor $color): GameState
    {
        return new GameState(app(GameSessionMapper::class)->boardFromArray($rows), $color, GameStatus::ACTIVE);
    }

    /** Maximum de prises réalisables en un tour (vraies règles du moteur). */
    public function max(GameState $s): int
    {
        return $this->best($s, null);
    }

    private function best(GameState $s, ?string $active): int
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

        $best = 0;
        foreach ($opts as $o) {
            $c = clone $s;
            $this->captures->executeCapture($c, $o->toMove());
            $this->promotion->afterAction($c, $o->pieceId);
            $best = max($best, 1 + $this->best($c, $o->pieceId));
        }

        return $best;
    }

    /** Rejoue les coups envoyés par le client avec les vraies règles. Renvoie le nombre de prises. */
    public function verify(Puzzle $p, array $moves): int
    {
        $s = $this->state($p->board, PieceColor::from($p->color));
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

    public function store(array $boardRows, string $color, int $goal, ?string $title, ?int $gameId = null): bool
    {
        $hash = md5(json_encode($boardRows) . $color);

        return DB::table('puzzles')->insertOrIgnore([
            'title' => $title, 'board' => json_encode($boardRows), 'color' => $color, 'goal' => $goal,
            'source_game_id' => $gameId, 'hash' => $hash, 'created_at' => now(), 'updated_at' => now(),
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
}
