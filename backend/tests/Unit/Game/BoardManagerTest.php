<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\Position;
use App\Enums\Game\PieceColor;
use App\Services\Game\BoardManager;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BoardManagerTest extends TestCase
{
    private BoardManager $bm;

    protected function setUp(): void
    {
        $this->bm = new BoardManager();
    }

    public function test_board_is_5x5(): void
    {
        $board = $this->bm->createInitialBoard();
        $this->assertCount(5, $board);
        foreach ($board as $row) {
            $this->assertCount(5, $row);
        }
    }

    public function test_twelve_pieces_each_and_one_empty_square(): void
    {
        $state = $this->bm->createInitialState();
        $this->assertSame(12, $this->bm->countPieces($state, PieceColor::BLACK));
        $this->assertSame(12, $this->bm->countPieces($state, PieceColor::WHITE));

        $empty = 0;
        foreach ($state->board as $row) {
            foreach ($row as $p) {
                $empty += $p === null ? 1 : 0;
            }
        }
        $this->assertSame(1, $empty);
    }

    public function test_black_starts(): void
    {
        $this->assertSame(PieceColor::BLACK, $this->bm->createInitialState()->currentPlayer);
    }

    public function test_move_piece(): void
    {
        $state = $this->bm->createInitialState();
        $piece = $this->bm->getPieceAt($state, new Position(1, 2));

        $this->bm->movePiece($state, new Position(1, 2), new Position(2, 2));

        $this->assertTrue($this->bm->isEmpty($state, new Position(1, 2)));
        $this->assertSame($piece, $this->bm->getPieceAt($state, new Position(2, 2)));
    }

    public function test_remove_piece_and_count(): void
    {
        $state = $this->bm->createInitialState();
        $removed = $this->bm->removePiece($state, new Position(0, 0));

        $this->assertNotNull($removed);
        $this->assertSame(11, $this->bm->countPieces($state, PieceColor::BLACK));
    }

    public function test_find_piece_by_id(): void
    {
        $state = $this->bm->createInitialState();
        $this->assertTrue($this->bm->findPiecePosition($state, 'B1')->equals(new Position(0, 0)));
        $this->assertNull($this->bm->findPiecePosition($state, 'X99'));
    }

    public function test_rejects_out_of_board_position(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->bm->getPieceAt($this->bm->createInitialState(), new Position(5, 0));
    }
}
