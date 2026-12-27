<?php

namespace Tests\Feature\Game;

use App\Actions\Game\ResignGameAction;
use App\Actions\Game\StartGameAction;
use App\Enums\Game\GameMode;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RematchApiTest extends TestCase
{
    use RefreshDatabase;

    private function finishedGame(User $black, User $white): Game
    {
        $game = app(StartGameAction::class)->execute($black, $white, GameMode::RANKED, TimeControl::FIVE_MINUTES);
        app(ResignGameAction::class)->execute($game, $white);

        return $game->fresh();
    }

    public function test_rematch_offer_accept_and_swapped_colors(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $game = $this->finishedGame($a, $b); // a = noirs, b = blancs

        Sanctum::actingAs($a);
        $this->getJson("/api/games/{$game->id}/rematch")->assertOk()->assertJsonPath('status', 'none');
        $this->postJson("/api/games/{$game->id}/rematch")->assertOk()->assertJsonPath('status', 'offered');
        $this->getJson("/api/games/{$game->id}/rematch")->assertJsonPath('status', 'offered');

        Sanctum::actingAs($b);
        $this->getJson("/api/games/{$game->id}/rematch")->assertJsonPath('status', 'received');
        $newId = $this->postJson("/api/games/{$game->id}/rematch")
            ->assertOk()->assertJsonPath('status', 'started')->json('game_id');

        $new = Game::findOrFail($newId);
        $this->assertSame('ranked', $new->game_mode->value);
        $this->assertSame('5m', $new->time_control->value);

        $black = $new->players->first(fn ($p) => $p->color === PieceColor::BLACK);
        $this->assertSame($b->id, (int) $black->user_id); // couleurs inversées

        Sanctum::actingAs($a);
        $this->getJson("/api/games/{$game->id}/rematch")
            ->assertJsonPath('status', 'started')->assertJsonPath('game_id', $newId);
    }

    public function test_rematch_needs_a_finished_game(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $game = app(StartGameAction::class)->execute($a, $b, GameMode::CASUAL, TimeControl::UNLIMITED);

        Sanctum::actingAs($a);
        $this->postJson("/api/games/{$game->id}/rematch")->assertStatus(422);
    }

    public function test_no_rematch_against_the_ai(): void
    {
        $a = User::factory()->create();

        Sanctum::actingAs($a);
        $id = $this->postJson('/api/ai/games', ['difficulty' => 'beginner', 'color' => 'black'])->assertCreated()->json('game_id');
        $this->postJson("/api/games/$id/resign", ['action_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk();

        $this->postJson("/api/games/$id/rematch")->assertStatus(422);
    }

    public function test_a_stranger_cannot_use_the_rematch_routes(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $game = $this->finishedGame($a, $b);

        Sanctum::actingAs($c);
        $this->getJson("/api/games/{$game->id}/rematch")->assertForbidden();
        $this->postJson("/api/games/{$game->id}/rematch")->assertForbidden();
    }
}
