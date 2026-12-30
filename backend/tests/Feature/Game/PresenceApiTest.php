<?php

namespace Tests\Feature\Game;

use App\Actions\Game\ResignGameAction;
use App\Actions\Game\StartGameAction;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\TimeControl;
use App\Events\Game\GameFinished;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PresenceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: Game, 1: User, 2: User} a = noirs, b = blancs */
    private function game(GameMode $mode = GameMode::CASUAL, TimeControl $tc = TimeControl::UNLIMITED): array
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        return [app(StartGameAction::class)->execute($a, $b, $mode, $tc), $a, $b];
    }

    private function beat(User $u, Game $g)
    {
        Sanctum::actingAs($u);

        return $this->postJson("/api/games/{$g->id}/heartbeat");
    }

    public function test_heartbeat_marks_the_player_present_and_requires_participation(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        [$game, $a] = $this->game();

        Carbon::setTestNow('2026-11-27 12:00:10');
        $this->beat($a, $game)
            ->assertOk()
            ->assertJsonPath('finished', false)
            ->assertJsonPath('presence.tracked', true)
            ->assertJsonPath('presence.online', true);

        $seen = GamePlayer::where('game_id', $game->id)->where('user_id', $a->id)->first()->last_seen_at;
        $this->assertSame(Carbon::now()->timestamp, $seen->timestamp);

        $this->beat(User::factory()->create(), $game)->assertForbidden();
    }

    public function test_a_silent_opponent_is_shown_offline_but_the_game_goes_on(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        [$game, $a] = $this->game();

        Carbon::setTestNow('2026-11-27 12:00:30');
        $this->beat($a, $game)
            ->assertOk()
            ->assertJsonPath('finished', false)
            ->assertJsonPath('presence.online', false)
            ->assertJsonPath('presence.away_seconds', 30);

        Carbon::setTestNow('2026-11-27 12:01:00'); // exactement le délai : pas encore perdu
        $this->beat($a, $game)->assertJsonPath('finished', false);
        $this->assertSame(GameStatus::ACTIVE, $game->fresh()->status);
    }

    public function test_prolonged_disconnection_loses_the_game_and_updates_the_ranking(): void
    {
        Event::fake([GameFinished::class]);
        Carbon::setTestNow('2026-11-27 12:00:00');
        [$game, $a] = $this->game(GameMode::RANKED, TimeControl::FIVE_MINUTES);

        Carbon::setTestNow('2026-11-27 12:01:01'); // 61 s : l'adversaire n'a plus donné signe de vie
        $this->beat($a, $game)->assertOk()->assertJsonPath('finished', true);

        $game->refresh();
        $this->assertSame(GameStatus::FINISHED, $game->status);
        $this->assertSame($a->id, (int) $game->winner_id);
        $this->assertSame('abandonment', $game->result_reason->value);
        $this->assertSame(2, Rating::count());
        Event::assertDispatched(GameFinished::class, fn ($e) => $e->gameId === $game->id);
    }

    public function test_a_player_who_comes_back_in_time_keeps_the_game(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        [$game, $a, $b] = $this->game();

        Carbon::setTestNow('2026-11-27 12:00:50');
        $this->beat($b, $game)->assertJsonPath('finished', false); // b revient

        Carbon::setTestNow('2026-11-27 12:01:30'); // a est silencieux depuis 90 s, b depuis 40 s
        $this->beat($b, $game)->assertJsonPath('finished', true);

        $this->assertSame($b->id, (int) $game->fresh()->winner_id);
    }

    public function test_games_against_the_ai_are_never_abandoned(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $id = $this->postJson('/api/ai/games', ['difficulty' => 'beginner', 'color' => 'black'])->assertCreated()->json('game_id');

        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        $this->postJson("/api/games/$id/heartbeat")
            ->assertOk()
            ->assertJsonPath('finished', false)
            ->assertJsonPath('presence.tracked', false);

        $this->assertSame(GameStatus::ACTIVE, Game::findOrFail($id)->status);
    }

    public function test_heartbeat_on_a_finished_game_reports_it(): void
    {
        [$game, $a, $b] = $this->game();
        app(ResignGameAction::class)->execute($game, $b);

        $this->beat($a, $game)
            ->assertOk()
            ->assertJsonPath('finished', true)
            ->assertJsonPath('presence.tracked', false);
    }

    public function test_guests_cannot_send_heartbeats(): void
    {
        [$game] = $this->game();
        $token = $this->postJson('/api/auth/guest')->json('token');

        $this->withToken($token)->postJson("/api/games/{$game->id}/heartbeat")->assertForbidden();
    }
}
