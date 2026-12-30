<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use App\Services\Game\BoardManager;
use App\Services\Game\MovementGenerator;
use App\Services\Game\MoveValidator;
use PHPUnit\Framework\TestCase;

class MoveValidatorTest extends TestCase
{
    use BuildsBoards;

    private MoveValidator $validator;

    protected function setUp(): void
    {
        $bm = new BoardManager();
        $this->validator = new MoveValidator($bm, new MovementGenerator($bm));
    }

    private function move(int $fr, int $fc, int $tr, int $tc): Move
    {
        return new Move(new Position($fr, $fc), new Position($tr, $tc));
    }

    public function test_accepts_legal_forward_move(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);

        $this->assertTrue($this->validator->validateMove($s, $this->move(2, 2, 3, 2), PieceColor::BLACK)->valid);
    }

    public function test_rejects_diagonal(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);

        $this->assertFalse($this->validator->validateMove($s, $this->move(2, 2, 3, 3), PieceColor::BLACK)->valid);
    }

    public function test_rejects_backward_move_of_normal_piece(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);

        $this->assertFalse($this->validator->validateMove($s, $this->move(2, 2, 1, 2), PieceColor::BLACK)->valid);
    }

    public function test_rejects_out_of_board(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 4, 2);

        $this->assertFalse($this->validator->validateMove($s, $this->move(4, 2, 5, 2), PieceColor::BLACK)->valid);
    }

    public function test_rejects_occupied_destination(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 3, 2);

        $this->assertFalse($this->validator->validateMove($s, $this->move(2, 2, 3, 2), PieceColor::BLACK)->valid);
    }

    public function test_rejects_wrong_turn_and_opponent_piece(): void
    {
        $s = $this->emptyState(PieceColor::BLACK);
        $this->put($s, 'W1', PieceColor::WHITE, 3, 2);

        $this->assertFalse($this->validator->validateMove($s, $this->move(3, 2, 2, 2), PieceColor::WHITE)->valid); // hors tour
        $this->assertFalse($this->validator->validateMove($s, $this->move(3, 2, 2, 2), PieceColor::BLACK)->valid); // pièce adverse
    }

    public function test_rejects_king_jumping_over_a_piece(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'BK1', PieceColor::BLACK, 2, 0, PieceType::KING);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);

        $this->assertFalse($this->validator->validateMove($s, $this->move(2, 0, 2, 4), PieceColor::BLACK)->valid);
        $this->assertTrue($this->validator->validateMove($s, $this->move(2, 0, 2, 1), PieceColor::BLACK)->valid);
    }

    public function test_rejects_when_game_not_active_or_chain_in_progress(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);

        $s->activePieceId = 'B1';
        $this->assertFalse($this->validator->validateMove($s, $this->move(2, 2, 3, 2), PieceColor::BLACK)->valid);

        $s->activePieceId = null;
        $s->status = GameStatus::FINISHED;
        $this->assertFalse($this->validator->validateMove($s, $this->move(2, 2, 3, 2), PieceColor::BLACK)->valid);
    }
}
