<?php

namespace Tests\Feature\Game;

use App\Actions\Game\PlayMoveAction;
use App\Actions\Game\StartGameAction;
use App\Broadcasting\GameChannel;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use App\Events\Game\GameFinished;
use App\Events\Game\GameStarted;
use App\Events\Game\MovePlayed;
use App\Events\Game\SurplaceClaimed;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RealtimeTest extends TestCase
{
    use RefreshDatabase;

    private User $black;
    private User $white;

    protected function setUp(): void
    {
        parent::setUp();
        $this->black = User::factory()->create();
        $this->white = User::factory()->create();
        Event::fake([GameStarted::class, MovePlayed::class, SurplaceClaimed::class, GameFinished::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function start(GameMode $m = GameMode::CASUAL, TimeControl $t = TimeControl::UNLIMITED): Game
    {
        return app(StartGameAction::class)->execute($this->black, $this->white, $m, $t);
    }

    private function mv(int $fr, int $fc, int $tr, int $tc): Move
    {
        return new Move(new Position($fr, $fc), new Position($tr, $tc));
    }

    public function test_game_started_is_broadcast(): void
    {
        $game = $this->start();

        Event::assertDispatched(GameStarted::class, fn ($e) => $e->gameId === $game->id
            && $e->payload['version'] === 1
            && $e->payload['state']['current_player'] === 'black');
    }

    public function test_move_played_is_broadcast_with_new_state(): void
    {
        $game = $this->start();

        app(PlayMoveAction::class)->execute($game, $this->black, $this->mv(1, 2, 2, 2), 1);

        Event::assertDispatched(MovePlayed::class, fn ($e) => $e->gameId === $game->id
            && $e->payload['version'] === 2
            && $e->payload['state']['current_player'] === 'white'
            && $e->payload['events'][0]['type'] === 'move');
        Event::assertNotDispatched(GameFinished::class);
    }

    public function test_rejected_move_broadcasts_nothing(): void
    {
        $game = $this->start();

        app(PlayMoveAction::class)->execute($game, $this->white, $this->mv(3, 2, 2, 2), 1); // hors tour
        app(PlayMoveAction::class)->execute($game, $this->black, $this->mv(1, 1, 2, 2), 1); // diagonale

        Event::assertNotDispatched(MovePlayed::class);
    }

    public function test_resign_broadcasts_game_finished_only(): void
    {
        $game = $this->start();
        Sanctum::actingAs($this->white);

        $this->postJson("/api/games/{$game->id}/resign", ['action_id' => (string) Str::uuid()])->assertOk();

        Event::assertDispatched(GameFinished::class, fn ($e) => $e->payload['state']['result']['winner'] === 'black');
        Event::assertNotDispatched(MovePlayed::class);
    }

    public function test_events_use_a_private_channel_per_game(): void
    {
        $event = new MovePlayed(5, ['version' => 2]);

        $this->assertSame('presence-game.5', $event->broadcastOn()[0]->name);
        $this->assertSame('move.played', $event->broadcastAs());
        $this->assertSame(['version' => 2], $event->broadcastWith());
    }

    public function test_only_participants_can_join_the_game_channel(): void
    {
        $game = $this->start();
        $channel = new GameChannel();

        $this->assertNotFalse($channel->join($this->black, $game->id));
        $this->assertNotFalse($channel->join($this->white, $game->id));
        $this->assertFalse($channel->join(User::factory()->create(), $game->id));
    }

    public function test_timeout_command_finishes_expired_games_without_any_action(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $game = $this->start(GameMode::RANKED, TimeControl::FIVE_MINUTES);

        Carbon::setTestNow('2026-11-25 12:04:59');
        $this->artisan('game:check-timeouts')->assertExitCode(0);
        $this->assertSame('active', $game->fresh()->status->value);

        Carbon::setTestNow('2026-11-25 12:05:00'); // exactement à l'échéance
        $this->artisan('game:check-timeouts')->assertExitCode(0);

        $game->refresh();
        $this->assertSame('finished', $game->status->value);
        $this->assertSame('timeout', $game->result_reason->value);
        $this->assertNotNull($game->finished_at);
        Event::assertDispatched(GameFinished::class, fn ($e) => $e->gameId === $game->id);
    }

    public function test_timeout_command_ignores_unlimited_games(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $game = $this->start();

        Carbon::setTestNow('2026-11-26 12:00:00');
        $this->artisan('game:check-timeouts')->assertExitCode(0);

        $this->assertSame('active', $game->fresh()->status->value);
    }

    public function test_timeout_command_is_idempotent(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $game = $this->start(GameMode::RANKED, TimeControl::TEN_MINUTES);

        Carbon::setTestNow('2026-11-25 12:11:00');
        $this->artisan('game:check-timeouts')->assertExitCode(0);
        $this->artisan('game:check-timeouts')->assertExitCode(0);

        $this->assertSame(1, $game->events()->where('event_type', 'game_finished')->count());
    }

    public function test_reconnection_returns_missed_events_only(): void
    {
        $game = $this->start();
        app(PlayMoveAction::class)->execute($game, $this->black, $this->mv(1, 2, 2, 2), 1);

        Sanctum::actingAs($this->white);

        $this->getJson("/api/games/{$game->id}/events?after_version=1")
            ->assertOk()
            ->assertJsonPath('current_version', 2)
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.type', 'move');

        $this->getJson("/api/games/{$game->id}/events?after_version=2")
            ->assertOk()->assertJsonCount(0, 'events');

        $this->getJson("/api/games/{$game->id}")
            ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('current_player', 'white');
    }

    public function test_events_endpoint_is_reserved_to_participants(): void
    {
        $game = $this->start();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/games/{$game->id}/events")->assertForbidden();
    }
}
