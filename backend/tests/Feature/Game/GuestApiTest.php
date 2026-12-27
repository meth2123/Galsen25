<?php

namespace Tests\Feature\Game;

use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestApiTest extends TestCase
{
    use RefreshDatabase;

    private function guestToken(): string
    {
        $r = $this->postJson('/api/auth/guest')->assertCreated()->assertJsonPath('user.is_guest', true);

        return $r->json('token');
    }

    public function test_a_guest_can_play_against_the_ai_without_touching_rankings(): void
    {
        $token = $this->guestToken();

        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('is_guest', true);

        $id = $this->withToken($token)
            ->postJson('/api/ai/games', ['difficulty' => 'beginner', 'color' => 'black'])
            ->assertCreated()->assertJsonPath('game_mode', 'casual')->json('game_id');

        $this->withToken($token)->getJson("/api/games/$id")->assertOk();
        $this->assertSame(0, Rating::count());
    }

    public function test_a_guest_is_refused_everywhere_else(): void
    {
        $token = $this->guestToken();
        $other = User::factory()->create();

        $this->withToken($token)->postJson('/api/matchmaking/search', ['game_mode' => 'casual', 'time_control' => '5m'])->assertForbidden();
        $this->withToken($token)->postJson('/api/private-games', ['time_control' => '5m'])->assertForbidden();
        $this->withToken($token)->getJson('/api/friends')->assertForbidden();
        $this->withToken($token)->postJson('/api/games', [
            'opponent_id' => $other->id, 'game_mode' => 'casual', 'time_control' => 'unlimited',
        ])->assertForbidden();
    }

    public function test_a_guest_cannot_log_in_with_a_password(): void
    {
        $this->postJson('/api/auth/guest')->assertCreated();
        $guest = User::where('is_guest', true)->firstOrFail();

        $this->postJson('/api/auth/login', ['email' => $guest->email, 'password' => 'nimportequoi'])->assertStatus(422);
    }
}
