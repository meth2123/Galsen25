<?php

namespace Tests\Feature\Game;

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GameApiTest extends TestCase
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

    private function makeGame(User $as, User $opponent, array $extra = [])
    {
        Sanctum::actingAs($as);

        return $this->postJson('/api/games', array_merge([
            'opponent_id' => $opponent->id,
            'game_mode' => 'casual',
            'time_control' => 'unlimited',
            'color' => 'black',
        ], $extra));
    }

    private function body(int $version, array $from, array $to): array
    {
        return [
            'action_id' => (string) Str::uuid(),
            'version' => $version,
            'from' => ['row' => $from[0], 'col' => $from[1]],
            'to' => ['row' => $to[0], 'col' => $to[1]],
        ];
    }

    private function newCasualGameId(): int
    {
        return $this->makeGame($this->black, $this->white)->json('game_id');
    }

    public function test_unauthenticated_requests_are_refused(): void
    {
        $this->postJson('/api/games', [])->assertUnauthorized();
    }

    public function test_create_casual_game(): void
    {
        $this->makeGame($this->black, $this->white)
            ->assertCreated()
            ->assertJsonPath('your_color', 'black')
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('version', 1)
            ->assertJsonPath('current_player', 'black');

        $this->assertDatabaseCount('games', 1);
    }

    public function test_ranked_unlimited_is_rejected_by_the_api(): void
    {
        $this->makeGame($this->black, $this->white, ['game_mode' => 'ranked', 'time_control' => 'unlimited'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['time_control']);

        $this->assertDatabaseCount('games', 0);
    }

    public function test_cannot_play_against_yourself(): void
    {
        $this->makeGame($this->black, $this->black)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['opponent_id']);
    }

    public function test_ranked_game_is_timed_and_colors_are_assigned(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $r = $this->makeGame($this->black, $this->white, ['game_mode' => 'ranked', 'time_control' => '5m'])
            ->assertCreated()
            ->assertJsonPath('game_mode', 'ranked')
            ->assertJsonPath('time_control', '5m')
            ->assertJsonPath('clock.black_ms', 300000);

        $this->assertContains($r->json('your_color'), ['black', 'white']);
    }

    public function test_show_is_reserved_to_participants(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/games/$id")->assertForbidden();

        Sanctum::actingAs($this->white);
        $this->getJson("/api/games/$id")->assertOk()->assertJsonPath('your_color', 'white');
    }

    public function test_legal_move_is_accepted(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs($this->black);
        $this->postJson("/api/games/$id/moves", $this->body(1, [1, 2], [2, 2]))
            ->assertOk()
            ->assertJsonPath('accepted', true)
            ->assertJsonPath('state.version', 2)
            ->assertJsonPath('state.current_player', 'white');
    }

    public function test_same_action_id_is_never_executed_twice(): void
    {
        $id = $this->newCasualGameId();
        $payload = $this->body(1, [1, 2], [2, 2]);

        Sanctum::actingAs($this->black);
        $this->postJson("/api/games/$id/moves", $payload)->assertOk();
        $this->postJson("/api/games/$id/moves", $payload)->assertOk()->assertJsonPath('replayed', true);

        $this->assertDatabaseCount('game_moves', 1);
        $this->assertSame(2, Game::find($id)->version);
    }

    public function test_wrong_player_is_rejected(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs($this->white);
        $this->postJson("/api/games/$id/moves", $this->body(1, [3, 2], [2, 2]))
            ->assertStatus(422)
            ->assertJsonPath('accepted', false);

        $this->assertSame(1, Game::find($id)->version);
    }

    public function test_stale_version_gives_409(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs($this->black);
        $this->postJson("/api/games/$id/moves", $this->body(99, [1, 2], [2, 2]))->assertStatus(409);
    }

    public function test_invalid_payload_is_rejected(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs($this->black);
        $this->postJson("/api/games/$id/moves", $this->body(1, [9, 2], [2, 2]))
            ->assertStatus(422)->assertJsonValidationErrors(['from.row']);

        $payload = $this->body(1, [1, 2], [2, 2]);
        unset($payload['action_id']);
        $this->postJson("/api/games/$id/moves", $payload)
            ->assertStatus(422)->assertJsonValidationErrors(['action_id']);
    }

    public function test_surplace_without_window_is_rejected(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs($this->black);
        $this->postJson("/api/games/$id/surplace", [
            'action_id' => (string) Str::uuid(), 'version' => 1, 'piece_id' => 'B1',
        ])->assertStatus(422)->assertJsonPath('accepted', false);
    }

    public function test_end_chain_without_chain_is_rejected(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs($this->black);
        $this->postJson("/api/games/$id/end-chain", [
            'action_id' => (string) Str::uuid(), 'version' => 1,
        ])->assertStatus(422)->assertJsonPath('accepted', false);
    }

    public function test_resign_finishes_the_game(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs($this->white);
        $this->postJson("/api/games/$id/resign", ['action_id' => (string) Str::uuid()])
            ->assertOk()
            ->assertJsonPath('state.status', 'finished')
            ->assertJsonPath('result.winner', 'black')
            ->assertJsonPath('result.reason', 'resignation');

        Sanctum::actingAs($this->black);
        $this->postJson("/api/games/$id/moves", $this->body(2, [1, 2], [2, 2]))->assertStatus(422);
        $this->postJson("/api/games/$id/resign", ['action_id' => (string) Str::uuid()])->assertStatus(422);
    }

    public function test_timeout_is_detected_on_read_with_server_clock(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $id = $this->makeGame($this->black, $this->white, ['game_mode' => 'ranked', 'time_control' => '5m'])
            ->json('game_id');

        Carbon::setTestNow('2026-11-25 12:05:00');
        Sanctum::actingAs($this->white);

        $this->getJson("/api/games/$id")
            ->assertOk()
            ->assertJsonPath('status', 'finished')
            ->assertJsonPath('result.winner', 'white') // le noir jouait en premier
            ->assertJsonPath('result.reason', 'timeout');

        $this->assertNotNull(Game::find($id)->finished_at);
    }

    public function test_history_lists_moves_and_events(): void
    {
        $id = $this->newCasualGameId();

        Sanctum::actingAs($this->black);
        $this->postJson("/api/games/$id/moves", $this->body(1, [1, 2], [2, 2]))->assertOk();

        $this->getJson("/api/games/$id/history")
            ->assertOk()
            ->assertJsonCount(1, 'moves')
            ->assertJsonCount(2, 'events')
            ->assertJsonPath('events.0.type', 'game_started')
            ->assertJsonPath('events.1.type', 'move');
    }

    public function test_register_login_and_me(): void
    {
        $token = $this->postJson('/api/auth/register', [
            'name' => 'Awa', 'email' => 'awa@example.com', 'password' => 'motdepasse123',
        ])->assertCreated()->json('token');

        $this->postJson('/api/auth/login', ['email' => 'awa@example.com', 'password' => 'mauvais'])
            ->assertStatus(422);

        $this->postJson('/api/auth/login', ['email' => 'awa@example.com', 'password' => 'motdepasse123'])
            ->assertOk()->assertJsonStructure(['token']);

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()->assertJsonPath('email', 'awa@example.com');
    }
}
