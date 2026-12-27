<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\Move;
use App\DTOs\Game\Piece;
use App\DTOs\Game\Position;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use App\Services\Game\BoardManager;
use App\Services\Game\CaptureChainService;
use App\Services\Game\CaptureService;
use App\Services\Game\PromotionService;
use PHPUnit\Framework\TestCase;

class PromotionServiceTest extends TestCase
{
    use BuildsBoards;

    private BoardManager $bm;
    private PromotionService $promo;
    private CaptureChainService $chain;

    protected function setUp(): void
    {
        $this->bm = new BoardManager();
        $this->promo = new PromotionService($this->bm);
        $this->chain = new CaptureChainService($this->bm, new CaptureService($this->bm));
    }

    private function mv(int $fr, int $fc, int $tr, int $tc): Move
    {
        return new Move(new Position($fr, $fc), new Position($tr, $tc));
    }

    public function test_promotion_on_last_row(): void
    {
        $black = new Piece('B1', PieceColor::BLACK, PieceType::NORMAL);
        $white = new Piece('W1', PieceColor::WHITE, PieceType::NORMAL);

        $this->assertTrue($this->promo->shouldPromote($black, new Position(4, 2)));
        $this->assertFalse($this->promo->shouldPromote($black, new Position(3, 2)));
        $this->assertTrue($this->promo->shouldPromote($white, new Position(0, 2)));
        $this->assertFalse($this->promo->shouldPromote($white, new Position(4, 2)));
    }

    public function test_promote_changes_type_and_keeps_id(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 4, 1);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 0);
        $this->put($s, 'W1', PieceColor::WHITE, 0, 4);

        $this->promo->promote($s, 'B1');

        $piece = $this->bm->getPieceAt($s, new Position(4, 1));
        $this->assertTrue($piece->isKing());
        $this->assertSame('B1', $piece->id);
        $this->assertSame(2, $this->bm->countPieces($s, PieceColor::BLACK));
    }

    public function test_king_is_not_promoted_again(): void
    {
        $king = new Piece('BK1', PieceColor::BLACK, PieceType::KING);

        $this->assertFalse($this->promo->shouldPromote($king, new Position(4, 1)));

        $s = $this->emptyState();
        $this->put($s, 'BK1', PieceColor::BLACK, 4, 1, PieceType::KING);
        $this->promo->promote($s, 'BK1');

        $this->assertTrue($this->bm->getPieceAt($s, new Position(4, 1))->isKing());
    }

    public function test_last_piece_becomes_king(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 0, 0);
        $this->put($s, 'W2', PieceColor::WHITE, 0, 1);

        $this->promo->checkLastPiecePromotion($s);

        $this->assertTrue($this->bm->getPieceAt($s, new Position(2, 2))->isKing());
        $this->assertFalse($this->bm->getPieceAt($s, new Position(0, 0))->isKing());
    }

    public function test_promotion_during_chain_then_king_rules(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 2, 0);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 4);
        $this->put($s, 'W1', PieceColor::WHITE, 3, 0);
        $this->put($s, 'W2', PieceColor::WHITE, 4, 2);
        $this->put($s, 'W3', PieceColor::WHITE, 0, 0);

        $r = $this->chain->continueChain($s, $this->mv(2, 0, 4, 0), [$this->promo, 'afterAction']);

        $this->assertTrue($this->bm->getPieceAt($s, new Position(4, 0))->isKing());
        $this->assertTrue($r->mustContinue);
        $this->assertSame('B1', $s->activePieceId);
        $this->assertSame(
            ['4,3', '4,4'],
            $this->keys(array_map(fn ($o) => $o->to, $r->nextCaptures))
        );
    }

    public function test_last_piece_promoted_after_enemy_capture(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 4, 4);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 0, 0);

        $this->chain->continueChain($s, $this->mv(1, 2, 3, 2), [$this->promo, 'afterAction']);

        $this->assertSame(1, $this->bm->countPieces($s, PieceColor::WHITE));
        $this->assertTrue($this->bm->getPieceAt($s, new Position(0, 0))->isKing());
    }
}
