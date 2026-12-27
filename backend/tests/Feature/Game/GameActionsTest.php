<?php

namespace Tests\Feature\Game;

use App\Actions\Game\PlayMoveAction;
use App\Actions\Game\ResignGameAction;
use App\Actions\Game\StartGameAction;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameEngine;
use App\Services\Game\GameSessionMapper;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class GameActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $black;
    private User $white;

    protected function setUp(): void
    {
        parent::setUp();
        $this->black = User::factory()->create();
        $this->white = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function start(GameMode $mode = GameMode::CASUAL, TimeControl $tc = TimeControl::UNLIMITED): Game
    {
        return app(StartGameAction::class)->execute($this->black, $this->white, $mode, $tc);
    }

    private function mv(int $fr, int $fc, int $tr, int $tc): Move
    {
        return new Move(new Position($fr, $fc), new Position($tr, $tc));
    }

    private function play(Game $game, User $user, Move $move, int $version)
    {
        return app(PlayMoveAction::class)->execute($game, $user, $move, $version);
    }

    public function test_start_creates_game_players_board_and_event(): void
    {
        $game = $this->start(GameMode::RANKED, TimeControl::FIVE_MINUTES);

        $this->assertSame(1, $game->version);
        $this->assertSame(GameStatus::ACTIVE, $game->status);
        $this->assertSame(PieceColor::BLACK, $game->current_player_color);
        $this->assertCount(2, $game->players);
        $this->assertSame(24, collect($game->board_state)->flatten(1)->filter()->count());
        $this->assertSame([300000, 300000], $game->players->pluck('remaining_time_ms')->all());
        $this->assertSame(['game_started'], $game->events()->pluck('event_type')->all());
    }

    public function test_ranked_unlimited_is_rejected_and_nothing_is_saved(): void
    {
        try {
            $this->start(GameMode::RANKED, TimeControl::UNLIMITED);
            $this->fail('Une partie classée illimitée aurait dû être refusée.');
        } catch (InvalidArgumentException) {
        }

        $this->assertSame(0, Game::count());
    }

    public function test_legal_move_is_persisted_with_move_and_event(): void
    {
        $game = $this->start();

        $r = $this->play($game, $this->black, $this->mv(1, 2, 2, 2), 1);
        $game->refresh();

        $this->assertTrue($r->accepted);
        $this->assertSame(2, $game->version);
        $this->assertSame(PieceColor::WHITE, $game->current_player_color);
        $this->assertSame(1, $game->moves()->count());
        $this->assertSame('move', $game->moves()->first()->action_type);
        $this->assertSame(['game_started', 'move'], $game->events()->orderBy('id')->pluck('event_type')->all());
    }

    public function test_wrong_player_is_rejected_and_nothing_changes(): void
    {
        $game = $this->start();

        $r = $this->play($game, $this->white, $this->mv(3, 2, 2, 2), 1);
        $game->refresh();

        $this->assertFalse($r->accepted);
        $this->assertSame(1, $game->version);
        $this->assertSame(0, $game->moves()->count());
    }

    public function test_stale_version_is_rejected(): void
    {
        $game = $this->start();

        $r = $this->play($game, $this->black, $this->mv(1, 2, 2, 2), 99);

        $this->assertFalse($r->accepted);
        $this->assertSame(1, $game->fresh()->version);
    }

    public function test_non_participant_is_refused(): void
    {
        $game = $this->start();
        $stranger = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        $this->play($game, $stranger, $this->mv(1, 2, 2, 2), 1);
    }

    public function test_timeout_finishes_the_game_with_server_clock(): void
    {
        Carbon::setTestNow('2026-11-24 12:00:00');
        $game = $this->start(GameMode::RANKED, TimeControl::FIVE_MINUTES);

        Carbon::setTestNow('2026-11-24 12:05:00'); // exactement 5 minutes plus tard
        $r = $this->play($game, $this->black, $this->mv(1, 2, 2, 2), 1);
        $game->refresh();

        $this->assertFalse($r->accepted);
        $this->assertSame(GameStatus::FINISHED, $game->status);
        $this->assertSame($this->white->id, (int) $game->winner_id);
        $this->assertSame($this->black->id, (int) $game->loser_id);
        $this->assertSame(GameResultReason::TIMEOUT, $game->result_reason);
        $this->assertNotNull($game->finished_at);
        $this->assertContains('game_finished', $game->events()->pluck('event_type')->all());
    }

    public function test_resignation_finishes_game_and_blocks_further_moves(): void
    {
        $game = $this->start();

        app(ResignGameAction::class)->execute($game, $this->white);
        $game->refresh();

        $this->assertSame(GameStatus::FINISHED, $game->status);
        $this->assertSame($this->black->id, (int) $game->winner_id);
        $this->assertSame(GameResultReason::RESIGNATION, $game->result_reason);

        $r = $this->play($game, $this->black, $this->mv(1, 2, 2, 2), $game->version);
        $this->assertFalse($r->accepted);
    }

    public function test_session_roundtrip_through_database(): void
    {
        $game = $this->start();
        $this->play($game, $this->black, $this->mv(1, 2, 2, 2), 1);

        $mapper = app(GameSessionMapper::class);
        $arr = app(GameEngine::class)->getState($mapper->toSession($game->fresh('players')), 0);

        $this->assertSame(2, $arr['version']);
        $this->assertSame('white', $arr['current_player']);
        $this->assertNotNull($arr['board'][2][2]);
        $this->assertNull($arr['board'][1][2]);
    }
}
