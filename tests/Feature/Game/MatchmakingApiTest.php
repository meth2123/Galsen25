<?php

namespace Tests\Feature\Game;

use App\Models\Game;
use App\Models\MatchmakingTicket;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MatchmakingApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function search(User $u, string $mode = 'ranked', string $tc = '5m')
    {
        Sanctum::actingAs($u);

        return $this->postJson('/api/matchmaking/search', ['game_mode' => $mode, 'time_control' => $tc]);
    }

    private function fetchStatus(User $u)
    {
        Sanctum::actingAs($u);

        return $this->getJson('/api/matchmaking/status');
    }

    public function test_two_ranked_players_are_matched_into_a_ranked_game(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        $this->search($a)->assertOk()->assertJsonPath('status', 'waiting');
        $r = $this->search($b)->assertOk()->assertJsonPath('status', 'matched');
        $id = $r->json('game_id');

        $this->fetchStatus($a)->assertOk()->assertJsonPath('status', 'matched')->assertJsonPath('game_id', $id);

        $game = Game::findOrFail($id);
        $this->assertSame('ranked', $game->game_mode->value);
        $this->assertSame('5m', $game->time_control->value);
        $this->assertEqualsCanonicalizing(
            [$a->id, $b->id],
            $game->players()->pluck('user_id')->map(fn ($i) => (int) $i)->all()
        );

        $this->fetchStatus($a)->assertJsonPath('status', 'idle'); // livrée une seule fois
    }

    public function test_ranked_unlimited_is_refused(): void
    {
        $a = User::factory()->create();

        $this->search($a, 'ranked', 'unlimited')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['time_control']);

        $this->assertSame(0, MatchmakingTicket::count());
    }

    public function test_casual_unlimited_queue_works(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        $this->search($a, 'casual', 'unlimited')->assertJsonPath('status', 'waiting');
        $r = $this->search($b, 'casual', 'unlimited')->assertJsonPath('status', 'matched');

        $this->assertSame('casual', Game::findOrFail($r->json('game_id'))->game_mode->value);
    }

    public function test_different_time_controls_never_match(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        $this->search($a, 'ranked', '5m')->assertJsonPath('status', 'waiting');
        $this->search($b, 'ranked', '10m')->assertJsonPath('status', 'waiting');

        $this->assertSame(0, Game::count());
    }

    public function test_rating_window_widens_with_waiting_time(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        foreach ([[$a, 1500.0], [$b, 2200.0]] as [$user, $value]) {
            Rating::create([
                'user_id' => $user->id, 'time_control' => '5m', 'rating' => $value,
                'rating_deviation' => 80.0, 'volatility' => 0.06, 'games_played' => 3,
            ]);
        }

        Carbon::setTestNow('2026-11-26 12:00:00');
        $this->search($a)->assertJsonPath('status', 'waiting');
        $this->search($b)->assertJsonPath('status', 'waiting'); // 700 points d'écart : trop tôt

        $matched = null;
        for ($i = 0; $i < 8; $i++) {
            Carbon::setTestNow(Carbon::now()->addSeconds(10));
            $this->fetchStatus($a)->assertOk();
            $s = $this->fetchStatus($b)->assertOk();

            if ($s->json('status') === 'matched') {
                $matched = $s;
                break;
            }
        }

        $this->assertNotNull($matched, "Les joueurs auraient dû finir par être appariés.");
    }

    public function test_cancel_removes_the_player_from_the_queue(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        $this->search($a)->assertJsonPath('status', 'waiting');

        Sanctum::actingAs($a);
        $this->deleteJson('/api/matchmaking/search')->assertOk()->assertJsonPath('status', 'idle');

        $this->search($b)->assertJsonPath('status', 'waiting');
        $this->assertSame(0, Game::count());
    }

    public function test_absent_players_are_not_matched(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        Carbon::setTestNow('2026-11-26 12:00:00');
        $this->search($a)->assertJsonPath('status', 'waiting');

        Carbon::setTestNow('2026-11-26 12:00:30'); // A n'a plus donné signe de vie depuis 30 s
        $this->search($b)->assertJsonPath('status', 'waiting');

        $this->assertSame(0, Game::count());
    }

    public function test_searching_twice_never_duplicates_the_ticket_or_matches_yourself(): void
    {
        $a = User::factory()->create();

        $this->search($a)->assertJsonPath('status', 'waiting');
        $this->search($a)->assertJsonPath('status', 'waiting');

        $this->assertSame(1, MatchmakingTicket::where('status', 'waiting')->count());
        $this->assertSame(0, Game::count());
    }

    public function test_guests_cannot_use_matchmaking(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $this->search($guest)->assertForbidden();
    }
}
