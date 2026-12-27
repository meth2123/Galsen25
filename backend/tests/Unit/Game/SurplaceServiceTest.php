<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Services\Game\BoardManager;
use App\Services\Game\CaptureChainService;
use App\Services\Game\CaptureService;
use App\Services\Game\SurplaceService;
use DomainException;
use PHPUnit\Framework\TestCase;

class SurplaceServiceTest extends TestCase
{
    use BuildsBoards;

    private BoardManager $bm;
    private SurplaceService $surplace;
    private CaptureChainService $chain;

    protected function setUp(): void
    {
        $this->bm = new BoardManager();
        $captures = new CaptureService($this->bm);
        $this->surplace = new SurplaceService($this->bm, $captures);
        $this->chain = new CaptureChainService($this->bm, $captures);
    }

    private function mv(int $fr, int $fc, int $tr, int $tc): Move
    {
        return new Move(new Position($fr, $fc), new Position($tr, $tc));
    }

    /** B1 et B2 peuvent capturer, B3 non. */
    private function baseState()
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 4);
        $this->put($s, 'W2', PieceColor::WHITE, 1, 4);
        $this->put($s, 'B3', PieceColor::BLACK, 4, 0);
        $this->put($s, 'W3', PieceColor::WHITE, 4, 4);

        return $s;
    }

    private function openWindow($s): void
    {
        $this->surplace->createSurplaceWindow($s, $this->surplace->findEligiblePieces($s, PieceColor::BLACK));
    }

    public function test_finds_initially_eligible_pieces(): void
    {
        $ids = $this->surplace->findEligiblePieces($this->baseState(), PieceColor::BLACK);
        sort($ids);

        $this->assertSame(['B1', 'B2'], $ids);
    }

    public function test_non_capturing_move_is_a_violation(): void
    {
        $this->assertTrue($this->surplace->isViolation(['B1', 'B2'], false));
        $this->assertFalse($this->surplace->isViolation(['B1', 'B2'], true));
        $this->assertFalse($this->surplace->isViolation([], false));
    }

    public function test_opponent_claims_and_piece_is_removed(): void
    {
        $s = $this->baseState();
        $this->openWindow($s);

        $this->assertSame(GameStatus::SURPLACE_WINDOW, $s->status);
        $this->assertTrue($this->surplace->canClaim($s, 'B1'));

        $result = $this->surplace->claim($s, 'B1', PieceColor::WHITE);

        $this->assertSame('B1', $result->removedPiece->id);
        $this->assertTrue($this->bm->isEmpty($s, new Position(1, 2)));
        $this->assertSame(GameStatus::ACTIVE, $s->status);
        $this->assertNull($s->surplaceOptions);
        $this->assertSame(2, $this->bm->countPieces($s, PieceColor::BLACK));
    }

    public function test_rejects_non_eligible_piece(): void
    {
        $s = $this->baseState();
        $this->openWindow($s);

        $this->assertFalse($this->surplace->canClaim($s, 'B3'));

        $this->expectException(DomainException::class);
        $this->surplace->claim($s, 'B3', PieceColor::WHITE);
    }

    public function test_opponent_chooses_among_several_eligible_pieces(): void
    {
        $s = $this->baseState();
        $this->openWindow($s);

        $result = $this->surplace->claim($s, 'B2', PieceColor::WHITE);

        $this->assertSame('B2', $result->removedPiece->id);
        $this->assertNotNull($this->bm->getPieceAt($s, new Position(1, 2))); // B1 reste
    }

    public function test_only_the_opponent_can_claim(): void
    {
        $s = $this->baseState();
        $this->openWindow($s);

        $this->expectException(DomainException::class);
        $this->surplace->claim($s, 'B1', PieceColor::BLACK);
    }

    public function test_rejects_claim_after_expiry(): void
    {
        $s = $this->baseState();
        $this->openWindow($s);
        $this->surplace->expireWindow($s);

        $this->assertSame(GameStatus::ACTIVE, $s->status);
        $this->assertFalse($this->surplace->canClaim($s, 'B1'));

        $this->expectException(DomainException::class);
        $this->surplace->claim($s, 'B1', PieceColor::WHITE);
    }

    public function test_no_retroactive_claim_list_is_frozen(): void
    {
        $s = $this->baseState();
        $this->surplace->createSurplaceWindow($s, ['B1']); // seule B1 était éligible à l'origine

        $this->assertTrue($this->surplace->canClaim($s, 'B1'));
        $this->assertFalse($this->surplace->canClaim($s, 'B2')); // B2 peut capturer maintenant, mais n'était pas listée
    }

    public function test_no_window_means_no_claim(): void
    {
        $s = $this->baseState();

        $this->assertFalse($this->surplace->canClaim($s, 'B1'));

        $this->expectException(DomainException::class);
        $this->surplace->claim($s, 'B1', PieceColor::WHITE);
    }

    public function test_initial_surplace_cancelled_after_a_capture(): void
    {
        $s = $this->baseState();
        $eligible = $this->surplace->findEligiblePieces($s, PieceColor::BLACK);

        $this->chain->continueChain($s, $this->mv(1, 2, 3, 2)); // B1 capture

        $this->assertFalse($this->surplace->isViolation($eligible, true));
        $this->assertSame(GameStatus::ACTIVE, $s->status);
    }

    public function test_forgotten_continuation_gives_surplace_on_active_piece(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 0, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 1, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 2);

        $r = $this->chain->continueChain($s, $this->mv(0, 2, 2, 2));
        $this->assertTrue($r->mustContinue);

        $forgotten = $this->chain->stopChain($s);

        $this->assertSame('B1', $forgotten);
        $this->assertNull($s->activePieceId);

        $this->surplace->createSurplaceWindow($s, [$forgotten]);
        $this->assertTrue($this->surplace->canClaim($s, 'B1'));

        $this->surplace->claim($s, 'B1', PieceColor::WHITE);
        $this->assertTrue($this->bm->isEmpty($s, new Position(2, 2)));
    }

    public function test_stop_chain_without_active_chain_throws(): void
    {
        $this->expectException(DomainException::class);
        $this->chain->stopChain($this->emptyState());
    }
}
