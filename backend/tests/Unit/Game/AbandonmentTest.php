<?php

namespace Tests\Unit\Game;

use App\Enums\Game\GameMode;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Services\Game\GameEngine;
use DomainException;
use PHPUnit\Framework\TestCase;

class AbandonmentTest extends TestCase
{
    public function test_absent_player_loses_and_game_is_finished(): void
    {
        $engine = GameEngine::create();
        $session = $engine->startGame(GameMode::CASUAL, TimeControl::UNLIMITED, 0);

        $result = $engine->abandon($session, PieceColor::WHITE, 0);

        $this->assertSame(PieceColor::BLACK, $result->winner);
        $this->assertSame(GameResultReason::ABANDONMENT, $result->reason);
        $this->assertSame(GameStatus::FINISHED, $session->state->status);
        $this->assertNotNull($session->result);
    }

    public function test_a_finished_game_cannot_be_abandoned_again(): void
    {
        $engine = GameEngine::create();
        $session = $engine->startGame(GameMode::CASUAL, TimeControl::UNLIMITED, 0);
        $engine->abandon($session, PieceColor::BLACK, 0);

        $this->expectException(DomainException::class);
        $engine->abandon($session, PieceColor::WHITE, 0);
    }
}
