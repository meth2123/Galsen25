<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\GameResult;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use App\Services\Game\BoardManager;
use App\Services\Game\CaptureService;
use App\Services\Game\GameResultService;
use App\Services\Game\MovementGenerator;
use DomainException;
use LogicException;
use PHPUnit\Framework\TestCase;

class GameResultServiceTest extends TestCase
{
    use BuildsBoards;

    private BoardManager $bm;
    private CaptureService $captures;
    private GameResultService $svc;

    protected function setUp(): void
    {
        $this->bm = new BoardManager();
        $this->captures = new CaptureService($this->bm);
        $this->svc = new GameResultService($this->bm, new MovementGenerator($this->bm), $this->captures);
    }

    public function test_player_with_zero_pieces_loses(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 2, 3);

        $r = $this->svc->checkGameResult($s);

        $this->assertSame(PieceColor::WHITE, $r->winner);
        $this->assertSame(GameResultReason::ELIMINATION, $r->reason);
    }

    public function test_last_king_can_be_captured(): void
    {
        $s = $this->emptyState(PieceColor::WHITE);
        $this->put($s, 'BK1', PieceColor::BLACK, 2, 2, PieceType::KING);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 3);
        $this->put($s, 'W2', PieceColor::WHITE, 0, 0);

        $this->captures->executeCapture($s, new Move(new Position(2, 3), new Position(2, 1)));
        $r = $this->svc->checkGameResult($s);

        $this->assertSame(PieceColor::WHITE, $r->winner);
        $this->assertSame(GameResultReason::ELIMINATION, $r->reason);
    }

    public function test_one_piece_each_is_a_draw(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 0, 0);

        $r = $this->svc->checkGameResult($s);

        $this->assertTrue($r->isDraw());
        $this->assertNull($r->winner);
        $this->assertSame(GameResultReason::DRAW_ONE_EACH, $r->reason);
    }

    public function test_elimination_has_priority_over_draw(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'W1', PieceColor::WHITE, 0, 0); // noir : 0 pièce, blanc : 1

        $r = $this->svc->checkGameResult($s);

        $this->assertFalse($r->isDraw());
        $this->assertSame(PieceColor::WHITE, $r->winner);
    }

    public function test_no_result_in_normal_positions(): void
    {
        $this->assertNull($this->svc->checkGameResult($this->bm->createInitialState()));

        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 2, 3);
        $this->put($s, 'W1', PieceColor::WHITE, 0, 0);
        $this->assertNull($this->svc->checkGameResult($s));
    }

    public function test_game_can_only_be_finished_once(): void
    {
        $s = $this->emptyState();
        $s->activePieceId = 'B1';
        $result = new GameResult(PieceColor::WHITE, GameResultReason::ELIMINATION);

        $this->svc->finish($s, $result);

        $this->assertSame(GameStatus::FINISHED, $s->status);
        $this->assertNull($s->activePieceId);

        $this->expectException(DomainException::class);
        $this->svc->finish($s, $result);
    }

    public function test_resignation_and_timeout_give_victory_to_opponent(): void
    {
        $r = $this->svc->resignation(PieceColor::BLACK);
        $this->assertSame(PieceColor::WHITE, $r->winner);
        $this->assertSame(GameResultReason::RESIGNATION, $r->reason);

        $t = $this->svc->timeout(PieceColor::WHITE);
        $this->assertSame(PieceColor::BLACK, $t->winner);
        $this->assertSame(GameResultReason::TIMEOUT, $t->reason);
    }

    public function test_blocked_position_is_reported_as_inconsistent(): void
    {
        $this->svc->assertHasLegalAction($this->bm->createInitialState());
        $this->addToAssertionCount(1);

        $s = $this->emptyState(PieceColor::BLACK);
        $this->put($s, 'B1', PieceColor::BLACK, 4, 4);
        $this->put($s, 'W1', PieceColor::WHITE, 4, 3);
        $this->put($s, 'W2', PieceColor::WHITE, 4, 2);

        $this->expectException(LogicException::class);
        $this->svc->assertHasLegalAction($s);
    }
}
