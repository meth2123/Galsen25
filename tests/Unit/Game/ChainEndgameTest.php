<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\ClockState;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Services\Game\GameEngine;
use PHPUnit\Framework\TestCase;

class ChainEndgameTest extends TestCase
{
    use BuildsBoards;

    public function test_chain_on_the_last_two_pieces_is_not_cut_short_by_a_draw(): void
    {
        $engine = GameEngine::create();
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 0, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 1, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 2);
        $session = new GameSession($s, new ClockState(null, null, null, null), GameMode::CASUAL, TimeControl::UNLIMITED);

        // Après la 1re prise : 1 pion contre 1, mais une 2e prise existe -> la partie continue.
        $r1 = $engine->playMove($session, PieceColor::BLACK, new Move(new Position(0, 2), new Position(2, 2)), 1, 0);

        $this->assertTrue($r1->accepted);
        $this->assertTrue($r1->mustContinue);
        $this->assertNull($r1->gameResult);
        $this->assertSame(GameStatus::ACTIVE, $session->state->status);

        // 2e prise : plus aucun pion blanc -> victoire, pas de nul.
        $r2 = $engine->playMove($session, PieceColor::BLACK, new Move(new Position(2, 2), new Position(4, 2)), 2, 0);

        $this->assertSame(PieceColor::BLACK, $r2->gameResult->winner);
        $this->assertSame(GameResultReason::ELIMINATION, $r2->gameResult->reason);
    }
}
