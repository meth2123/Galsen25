<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\PieceColor;
use App\Services\Game\BoardManager;
use App\Services\Game\CaptureChainService;
use App\Services\Game\CaptureService;
use App\Services\Game\MovementGenerator;
use App\Services\Game\MoveValidator;
use DomainException;
use PHPUnit\Framework\TestCase;

class CaptureChainServiceTest extends TestCase
{
    use BuildsBoards;

    private BoardManager $bm;
    private CaptureChainService $chain;

    protected function setUp(): void
    {
        $this->bm = new BoardManager();
        $this->chain = new CaptureChainService($this->bm, new CaptureService($this->bm));
    }

    private function mv(int $fr, int $fc, int $tr, int $tc): Move
    {
        return new Move(new Position($fr, $fc), new Position($tr, $tc));
    }

    private function twoStepState()
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 0, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 1, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 2);

        return $s;
    }

    public function test_detects_second_capture_then_ends(): void
    {
        $s = $this->twoStepState();

        $r1 = $this->chain->continueChain($s, $this->mv(0, 2, 2, 2));
        $this->assertTrue($r1->mustContinue);
        $this->assertSame('B1', $s->activePieceId);
        $this->assertCount(1, $r1->nextCaptures);

        $r2 = $this->chain->continueChain($s, $this->mv(2, 2, 4, 2));
        $this->assertFalse($r2->mustContinue);
        $this->assertNull($s->activePieceId);
        $this->assertNull($s->captureChain);
    }

    public function test_chain_ends_without_continuation(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);

        $r = $this->chain->continueChain($s, $this->mv(1, 2, 3, 2));

        $this->assertFalse($r->mustContinue);
        $this->assertNull($s->activePieceId);
    }

    public function test_player_chooses_between_several_continuations(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 1);
        $this->put($s, 'W3', PieceColor::WHITE, 3, 3);

        $r1 = $this->chain->continueChain($s, $this->mv(1, 2, 3, 2));
        $this->assertTrue($r1->mustContinue);
        $this->assertSame(
            ['3,0', '3,4'],
            $this->keys(array_map(fn ($o) => $o->to, $r1->nextCaptures))
        );

        $r2 = $this->chain->continueChain($s, $this->mv(3, 2, 3, 4));
        $this->assertFalse($r2->mustContinue);
        $this->assertSame('B1', $this->bm->getPieceAt($s, new Position(3, 4))->id);
    }

    public function test_cannot_interrupt_chain_with_a_simple_move(): void
    {
        $s = $this->twoStepState();
        $this->chain->continueChain($s, $this->mv(0, 2, 2, 2));

        $validator = new MoveValidator($this->bm, new MovementGenerator($this->bm));

        $this->assertFalse($validator->validateMove($s, $this->mv(2, 2, 2, 1), PieceColor::BLACK)->valid);
    }

    public function test_other_piece_cannot_capture_during_chain(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 1);
        $this->put($s, 'W3', PieceColor::WHITE, 3, 3);
        $this->put($s, 'B2', PieceColor::BLACK, 2, 0);
        $this->put($s, 'W4', PieceColor::WHITE, 2, 1);

        $this->chain->continueChain($s, $this->mv(1, 2, 3, 2));

        $this->expectException(DomainException::class);
        $this->chain->continueChain($s, $this->mv(2, 0, 2, 2));
    }

    public function test_same_piece_is_kept_during_chain(): void
    {
        $s = $this->twoStepState();

        $this->chain->continueChain($s, $this->mv(0, 2, 2, 2));

        $this->assertSame('B1', $s->activePieceId);
        $this->assertSame('B1', $this->bm->getPieceAt($s, new Position(2, 2))->id);
        $this->assertCount(1, $s->captureChain);
    }

    public function test_king_rules_apply_after_hook_promotes_the_piece(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 0);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 0);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 3);

        // Simule la promotion (branchée pour de vrai en Phase 4).
        $promote = function ($state, string $id): void {
            $state->board[3][0] = $state->board[3][0]->promoted();
        };

        $r = $this->chain->continueChain($s, $this->mv(1, 0, 3, 0), $promote);

        $this->assertTrue($r->mustContinue);
        $this->assertSame('B1', $s->activePieceId);
        $this->assertSame(
            ['3,4'],
            $this->keys(array_map(fn ($o) => $o->to, $r->nextCaptures))
        );
    }
}
