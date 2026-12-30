<?php

namespace Tests\Feature\Game;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LegalActionsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_actions_only_for_the_player_whose_turn_it_is(): void
    {
        $black = User::factory()->create();
        $white = User::factory()->create();

        Sanctum::actingAs($black);
        $id = $this->postJson('/api/games', [
            'opponent_id' => $white->id, 'game_mode' => 'casual', 'time_control' => 'unlimited', 'color' => 'black',
        ])->json('game_id');

        $this->getJson("/api/games/$id/legal-actions")
            ->assertOk()
            ->assertJsonCount(2, 'actions')
            ->assertJsonPath('actions.0.type', 'move')
            ->assertJsonPath('actions.0.capture', false);

        Sanctum::actingAs($white);
        $this->getJson("/api/games/$id/legal-actions")->assertOk()->assertJsonCount(0, 'actions');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/games/$id/legal-actions")->assertForbidden();
    }
}
