<?php

namespace Tests\Feature\Game;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_requires_authentication(): void
    {
        $this->getJson('/api/me/overview')->assertUnauthorized();
    }

    public function test_overview_lists_ratings_and_games(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        Sanctum::actingAs($me);
        $this->postJson('/api/games', [
            'opponent_id' => $other->id, 'game_mode' => 'casual', 'time_control' => 'unlimited', 'color' => 'black',
        ])->assertCreated();

        $this->getJson('/api/me/overview')
            ->assertOk()
            ->assertJsonPath('user.id', $me->id)
            ->assertJsonPath('ratings.5m.games_played', 0)
            ->assertJsonPath('ratings.10m.rating', null)
            ->assertJsonCount(1, 'games')
            ->assertJsonPath('games.0.result', 'playing')
            ->assertJsonPath('games.0.opponent', $other->name);
    }
}
