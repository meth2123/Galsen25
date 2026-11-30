<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\Position;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use App\Services\Game\BoardManager;
use App\Services\Game\MovementGenerator;
use PHPUnit\Framework\TestCase;

class MovementGeneratorTest extends TestCase
{
    use BuildsBoards;

    private MovementGenerator $gen;

    protected function setUp(): void
    {
        $this->gen = new MovementGenerator(new BoardManager());
    }

    public function test_black_normal_piece_moves_forward_left_right(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);

        $this->assertSame(['2,1', '2,3', '3,2'], $this->keys($this->gen->getNormalMoves($s, new Position(2, 2))));
    }

    public function test_white_normal_piece_moves_up(): void
    {
        $s = $this->emptyState(PieceColor::WHITE);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);

        $this->assertSame(['1,2', '2,1', '2,3'], $this->keys($this->gen->getNormalMoves($s, new Position(2, 2))));
    }

    public function test_normal_piece_never_moves_backward_or_diagonally(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $keys = $this->keys($this->gen->getNormalMoves($s, new Position(2, 2)));

        $this->assertNotContains('1,2', $keys); // arrière
        foreach (['1,1', '1,3', '3,1', '3,3'] as $diag) {
            $this->assertNotContains($diag, $keys);
        }
    }

    public function test_edges_and_blocked_squares(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 4, 0);
        $this->assertSame(['4,1'], $this->keys($this->gen->getNormalMoves($s, new Position(4, 0))));

        $this->put($s, 'W1', PieceColor::WHITE, 4, 1);
        $this->assertSame([], $this->gen->getNormalMoves($s, new Position(4, 0)));
    }

    public function test_king_moves_in_four_directions_over_several_squares(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'BK1', PieceColor::BLACK, 2, 2, PieceType::KING);

        $moves = $this->gen->getKingMoves($s, new Position(2, 2));

        $this->assertCount(8, $moves);
        $this->assertContains('0,2', $this->keys($moves));
        $this->assertContains('4,2', $this->keys($moves));
        $this->assertContains('2,0', $this->keys($moves));
        $this->assertContains('2,4', $this->keys($moves));
    }

    public function test_king_does_not_cross_pieces(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'BK1', PieceColor::BLACK, 2, 2, PieceType::KING);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 4);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 2);

        $keys = $this->keys($this->gen->getKingMoves($s, new Position(2, 2)));

        $this->assertContains('2,3', $keys);
        $this->assertNotContains('2,4', $keys);
        $this->assertContains('1,2', $keys);
        $this->assertNotContains('0,2', $keys);
    }

    public function test_initial_position_gives_black_exactly_two_moves(): void
    {
        $bm = new BoardManager();
        $state = $bm->createInitialState();

        $moves = $this->gen->getAllMoves($state, PieceColor::BLACK);

        $this->assertCount(2, $moves); // (1,2)->(2,2) et (2,1)->(2,2)
    }
}
