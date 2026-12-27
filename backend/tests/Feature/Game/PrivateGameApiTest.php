<?php

namespace Tests\Feature\Game;

use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrivateGameApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function create(User $u, array $extra = [])
    {
        Sanctum::actingAs($u);

        return $this->postJson('/api/private-games', array_merge(['time_control' => '10m', 'color' => 'black'], $extra));
    }

    public function test_create_then_join_starts_a_casual_game_with_the_chosen_colors(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        $code = $this->create($a)->assertCreated()->assertJsonPath('status', 'open')->json('code');
        $this->assertSame(6, strlen($code));

        Sanctum::actingAs($b);
        $gameId = $this->postJson('/api/private-games/join', ['code' => strtolower($code)])->assertOk()->json('game_id');

        $game = Game::findOrFail($gameId);
        $this->assertSame('casual', $game->game_mode->value); // une partie privée n'est jamais classée
        $this->assertSame('10m', $game->time_control->value);

        $black = $game->players->first(fn ($p) => $p->color === PieceColor::BLACK);
        $this->assertSame($a->id, (int) $black->user_id);

        Sanctum::actingAs($a);
        $this->getJson("/api/private-games/$code")
            ->assertOk()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('game_id', $gameId);
    }

    public function test_a_code_can_only_be_used_once(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $code = $this->create($a)->json('code');

        Sanctum::actingAs($b);
        $this->postJson('/api/private-games/join', ['code' => $code])->assertOk();

        Sanctum::actingAs($c);
        $this->postJson('/api/private-games/join', ['code' => $code])->assertStatus(422);
    }

    public function test_cannot_join_your_own_game(): void
    {
        $a = User::factory()->create();
        $code = $this->create($a)->json('code');

        $this->postJson('/api/private-games/join', ['code' => $code])->assertStatus(422);
    }

    public function test_unknown_code(): void
    {
        $a = User::factory()->create();

        Sanctum::actingAs($a);
        $this->postJson('/api/private-games/join', ['code' => 'ZZZZZZ'])->assertStatus(422);
        $this->getJson('/api/private-games/ZZZZZZ')->assertNotFound();
    }

    public function test_expired_code_is_refused(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $code = $this->create($a)->json('code');

        Carbon::setTestNow(now()->addMinutes(31));

        Sanctum::actingAs($b);
        $this->postJson('/api/private-games/join', ['code' => $code])->assertStatus(422);
        $this->getJson("/api/private-games/$code")->assertOk()->assertJsonPath('status', 'expired');
    }

    public function test_only_the_creator_can_cancel(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $code = $this->create($a)->json('code');

        Sanctum::actingAs($b);
        $this->deleteJson("/api/private-games/$code")->assertForbidden();

        Sanctum::actingAs($a);
        $this->deleteJson("/api/private-games/$code")->assertOk()->assertJsonPath('status', 'cancelled');

        Sanctum::actingAs($b);
        $this->postJson('/api/private-games/join', ['code' => $code])->assertStatus(422);
    }

    public function test_invalid_settings_are_refused(): void
    {
        $a = User::factory()->create();

        $this->create($a, ['color' => 'rouge'])->assertStatus(422)->assertJsonValidationErrors(['color']);
        $this->create($a, ['time_control' => '3m'])->assertStatus(422)->assertJsonValidationErrors(['time_control']);
    }

    public function test_guests_cannot_create_private_games(): void
    {
        $guest = User::factory()->create(['is_guest' => true]);

        $this->create($guest)->assertForbidden();
    }
}
