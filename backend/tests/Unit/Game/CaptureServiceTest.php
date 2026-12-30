<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use App\Services\Game\BoardManager;
use App\Services\Game\CaptureService;
use DomainException;
use PHPUnit\Framework\TestCase;

class CaptureServiceTest extends TestCase
{
    use BuildsBoards;

    private BoardManager $bm;
    private CaptureService $svc;

    protected function setUp(): void
    {
        $this->bm = new BoardManager();
        $this->svc = new CaptureService($this->bm);
    }

    private function tos(array $options): array
    {
        return $this->keys(array_map(fn ($o) => $o->to, $options));
    }

    public function test_forward_capture(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);

        $c = $this->svc->getNormalCaptures($s, new Position(1, 2));

        $this->assertCount(1, $c);
        $this->assertSame(['3,2'], $this->tos($c));
        $this->assertSame('W1', $c[0]->capturedPieceId);
    }

    public function test_horizontal_left_capture(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 1);

        $this->assertSame(['2,0'], $this->tos($this->svc->getNormalCaptures($s, new Position(2, 2))));
    }

    public function test_horizontal_right_capture(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 3);

        $this->assertSame(['2,4'], $this->tos($this->svc->getNormalCaptures($s, new Position(2, 2))));
    }

    public function test_white_captures_upward(): void
    {
        $s = $this->emptyState(PieceColor::WHITE);
        $this->put($s, 'W1', PieceColor::WHITE, 3, 2);
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);

        $this->assertSame(['1,2'], $this->tos($this->svc->getNormalCaptures($s, new Position(3, 2))));
    }

    public function test_normal_piece_cannot_capture_backward(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 1, 2);

        $this->assertCount(0, $this->svc->getNormalCaptures($s, new Position(2, 2)));
    }

    public function test_cannot_capture_diagonally(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 3, 3);

        $this->assertCount(0, $this->svc->getNormalCaptures($s, new Position(2, 2)));
    }

    public function test_cannot_capture_own_piece(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 3, 2);

        $this->assertCount(0, $this->svc->getNormalCaptures($s, new Position(2, 2)));
    }

    public function test_cannot_land_on_occupied_square(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 2);

        $this->assertCount(0, $this->svc->getNormalCaptures($s, new Position(1, 2)));
    }

    public function test_execute_capture_removes_exactly_one_piece(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 0, 0);

        $result = $this->svc->executeCapture($s, new Move(new Position(1, 2), new Position(3, 2)));

        $this->assertSame('W1', $result->capturedPiece->id);
        $this->assertSame(1, $this->bm->countPieces($s, PieceColor::WHITE));
        $this->assertSame('B1', $this->bm->getPieceAt($s, new Position(3, 2))->id);
        $this->assertTrue($this->bm->isEmpty($s, new Position(1, 2)));
        $this->assertTrue($this->bm->isEmpty($s, new Position(2, 2)));
    }

    public function test_king_captures_in_four_directions(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'BK1', PieceColor::BLACK, 2, 2, PieceType::KING);
        $this->put($s, 'W1', PieceColor::WHITE, 1, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 2);
        $this->put($s, 'W3', PieceColor::WHITE, 2, 1);
        $this->put($s, 'W4', PieceColor::WHITE, 2, 3);

        $c = $this->svc->getKingCaptures($s, new Position(2, 2));

        $this->assertCount(4, $c);
        $this->assertSame(['0,2', '2,0', '2,4', '4,2'], $this->tos($c));
    }

    public function test_king_can_choose_any_free_square_behind_captured_piece(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'BK1', PieceColor::BLACK, 2, 0, PieceType::KING);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);

        $this->assertSame(['2,3', '2,4'], $this->tos($this->svc->getKingCaptures($s, new Position(2, 0))));
    }

    public function test_king_cannot_jump_two_pieces_in_one_leap(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'BK1', PieceColor::BLACK, 2, 0, PieceType::KING);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 1);
        $this->put($s, 'W2', PieceColor::WHITE, 2, 2);

        $this->assertCount(0, $this->svc->getKingCaptures($s, new Position(2, 0)));
    }

    public function test_validate_capture(): void
    {
        $s = $this->emptyState(PieceColor::BLACK);
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);

        $good = new Move(new Position(1, 2), new Position(3, 2));
        $bad = new Move(new Position(1, 2), new Position(2, 2));

        $this->assertTrue($this->svc->validateCapture($s, $good, PieceColor::BLACK)->valid);
        $this->assertFalse($this->svc->validateCapture($s, $good, PieceColor::WHITE)->valid); // hors tour
        $this->assertFalse($this->svc->validateCapture($s, $bad, PieceColor::BLACK)->valid);  // illégale
    }

    public function test_execute_illegal_capture_throws(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);

        $this->expectException(DomainException::class);
        $this->svc->executeCapture($s, new Move(new Position(1, 2), new Position(2, 2)));
    }

    public function test_find_capturing_pieces(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 4);
        $this->put($s, 'W2', PieceColor::WHITE, 1, 4);
        $this->put($s, 'B3', PieceColor::BLACK, 4, 0);

        $ids = array_keys($this->svc->findCapturingPieces($s, PieceColor::BLACK));
        sort($ids);

        $this->assertSame(['B1', 'B2'], $ids);
    }
}
