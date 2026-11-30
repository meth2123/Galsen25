<?php

namespace Tests\Unit\Game;

use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Services\Game\GameClockService;
use PHPUnit\Framework\TestCase;

class GameClockServiceTest extends TestCase
{
    private GameClockService $svc;

    protected function setUp(): void
    {
        $this->svc = new GameClockService();
    }

    public function test_five_and_ten_minute_clocks(): void
    {
        $five = $this->svc->startClock(TimeControl::FIVE_MINUTES, PieceColor::BLACK, 0);
        $ten = $this->svc->startClock(TimeControl::TEN_MINUTES, PieceColor::BLACK, 0);

        $this->assertSame(300000, $five->blackMs);
        $this->assertSame(300000, $five->whiteMs);
        $this->assertSame(PieceColor::BLACK, $five->active);
        $this->assertSame(600000, $ten->blackMs);
    }

    public function test_unlimited_has_no_countdown(): void
    {
        $c = $this->svc->startClock(TimeControl::UNLIMITED, PieceColor::BLACK, 0);

        $this->assertNull($c->active);
        $this->assertNull($this->svc->getRemainingTime($c, PieceColor::BLACK, 10 ** 12));
        $this->assertFalse($this->svc->hasExpired($c, 10 ** 12));
    }

    public function test_active_player_clock_decreases(): void
    {
        $c = $this->svc->startClock(TimeControl::FIVE_MINUTES, PieceColor::BLACK, 0);

        $this->assertSame(290000, $this->svc->getRemainingTime($c, PieceColor::BLACK, 10000));
        $this->assertSame(300000, $this->svc->getRemainingTime($c, PieceColor::WHITE, 10000));
    }

    public function test_switching_changes_the_running_clock(): void
    {
        $c = $this->svc->startClock(TimeControl::FIVE_MINUTES, PieceColor::BLACK, 0);
        $this->svc->switchPlayerClock($c, PieceColor::WHITE, 10000);

        $this->assertSame(290000, $c->blackMs);
        $this->assertSame(PieceColor::WHITE, $c->active);
        $this->assertSame(295000, $this->svc->getRemainingTime($c, PieceColor::WHITE, 15000));
        $this->assertSame(290000, $this->svc->getRemainingTime($c, PieceColor::BLACK, 15000));
    }

    public function test_action_exactly_at_deadline_is_expired(): void
    {
        $c = $this->svc->startClock(TimeControl::FIVE_MINUTES, PieceColor::BLACK, 0);

        $this->assertFalse($this->svc->hasExpired($c, 299999));
        $this->assertTrue($this->svc->hasExpired($c, 300000));
        $this->assertTrue($this->svc->hasExpired($c, 400000));
    }

    public function test_pause_stops_the_countdown(): void
    {
        $c = $this->svc->startClock(TimeControl::FIVE_MINUTES, PieceColor::BLACK, 0);
        $this->svc->pauseClock($c, 5000);

        $this->assertSame(295000, $this->svc->getRemainingTime($c, PieceColor::BLACK, 99999));
        $this->assertFalse($this->svc->hasExpired($c, 10 ** 9));

        $this->svc->resumeClock($c, PieceColor::BLACK, 100000);
        $this->assertSame(285000, $this->svc->getRemainingTime($c, PieceColor::BLACK, 110000));
    }
}
