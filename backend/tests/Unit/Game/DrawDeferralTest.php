<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\ClockState;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\GameState;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use App\Enums\Game\TimeControl;
use App\Services\Game\GameEngine;
use PHPUnit\Framework\TestCase;

class DrawDeferralTest extends TestCase
{
    use BuildsBoards;

    private GameEngine $engine;

    protected function setUp(): void
    {
        $this->engine = GameEngine::create();
    }

    private function session(GameState $s): GameSession
    {
        return new GameSession($s, new ClockState(null, null, null, null), GameMode::CASUAL, TimeControl::UNLIMITED);
    }

    private function mv(int $fr, int $fc, int $tr, int $tc): Move
    {
        return new Move(new Position($fr, $fc), new Position($tr, $tc));
    }

    /** Roi blanc (0,4) et roi noir (4,4) : les blancs jouent. */
    private function kings(): GameSession
    {
        $s = $this->emptyState(PieceColor::WHITE);
        $this->put($s, 'WK1', PieceColor::WHITE, 0, 4, PieceType::KING);
        $this->put($s, 'BK1', PieceColor::BLACK, 4, 4, PieceType::KING);

        return $this->session($s);
    }

    public function test_the_draw_waits_when_the_next_player_can_capture_and_he_wins(): void
    {
        $session = $this->kings();

        // Le roi blanc se place juste à côté du roi noir : 1 pion chacun, mais les noirs peuvent capturer.
        $r1 = $this->engine->playMove($session, PieceColor::WHITE, $this->mv(0, 4, 3, 4), 1, 0);

        $this->assertTrue($r1->accepted);
        $this->assertNull($r1->gameResult);
        $this->assertSame(GameStatus::ACTIVE, $session->state->status);
        $this->assertSame(PieceColor::BLACK, $session->state->currentPlayer);

        $r2 = $this->engine->playMove($session, PieceColor::BLACK, $this->mv(4, 4, 2, 4), 2, 0);

        $this->assertSame(PieceColor::BLACK, $r2->gameResult->winner);
        $this->assertSame(GameResultReason::ELIMINATION, $r2->gameResult->reason);
    }

    public function test_the_draw_still_applies_when_nobody_can_capture(): void
    {
        $s = $this->emptyState(PieceColor::WHITE);
        $this->put($s, 'WK1', PieceColor::WHITE, 0, 4, PieceType::KING);
        $this->put($s, 'BK1', PieceColor::BLACK, 4, 0, PieceType::KING);
        $session = $this->session($s);

        $r = $this->engine->playMove($session, PieceColor::WHITE, $this->mv(0, 4, 1, 4), 1, 0);

        $this->assertTrue($r->gameResult->isDraw());
        $this->assertSame(GameStatus::FINISHED, $session->state->status);
    }

    public function test_refusing_the_capture_lets_the_opponent_claim_the_surplace_and_win(): void
    {
        $session = $this->kings();
        $this->engine->playMove($session, PieceColor::WHITE, $this->mv(0, 4, 3, 4), 1, 0);

        // Les noirs pouvaient capturer mais jouent ailleurs : pas de nul, une fenêtre de surplace s'ouvre.
        $r = $this->engine->playMove($session, PieceColor::BLACK, $this->mv(4, 4, 4, 3), 2, 0);

        $this->assertNull($r->gameResult);
        $this->assertTrue($r->surplaceWindowOpened);
        $this->assertSame(GameStatus::SURPLACE_WINDOW, $session->state->status);

        $claim = $this->engine->claimSurplace($session, PieceColor::WHITE, 'BK1', 3, 0);

        $this->assertSame(PieceColor::WHITE, $claim->gameResult->winner);
        $this->assertSame(GameStatus::FINISHED, $session->state->status);
    }
}
