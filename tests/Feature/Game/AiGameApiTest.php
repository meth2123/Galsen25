<?php

namespace Tests\Feature\Game;

use App\Enums\Game\AiDifficulty;
use App\Models\Game;
use App\Models\Rating;
use App\Models\User;
use App\Services\AI\BotUserProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiGameApiTest extends TestCase
{
    use RefreshDatabase;

    private User $human;

    protected function setUp(): void
    {
        parent::setUp();
        $this->human = User::factory()->create();
    }

    private function createAi(array $extra = [])
    {
        Sanctum::actingAs($this->human);

        return $this->postJson('/api/ai/games', array_merge([
            'difficulty' => 'beginner',
            'time_control' => 'unlimited',
            'color' => 'black',
        ], $extra));
    }

    public function test_unauthenticated_request_is_refused(): void
    {
        $this->postJson('/api/ai/games', ['difficulty' => 'beginner'])->assertUnauthorized();
    }

    public function test_create_game_as_black(): void
    {
        $this->createAi()
            ->assertCreated()
            ->assertJsonPath('your_color', 'black')
            ->assertJsonPath('game_mode', 'casual')
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('version', 1)
            ->assertJsonPath('current_player', 'black')
            ->assertJsonPath('players.white.name', 'IA Débutant');

        $this->assertSame('beginner', Game::first()->ai_difficulty);
    }

    public function test_ai_plays_first_when_the_human_is_white(): void
    {
        $this->createAi(['color' => 'white'])
            ->assertCreated()
            ->assertJsonPath('your_color', 'white')
            ->assertJsonPath('version', 2)
            ->assertJsonPath('current_player', 'white');

        $this->assertDatabaseCount('game_moves', 1);
    }

    public function test_ai_replies_after_the_human_move(): void
    {
        $id = $this->createAi()->json('game_id');

        $r = $this->postJson("/api/games/$id/moves", [
            'action_id' => (string) Str::uuid(),
            'version' => 1,
            'from' => ['row' => 1, 'col' => 2],
            'to' => ['row' => 2, 'col' => 2],
        ])->assertOk()->assertJsonPath('accepted', true);

        $this->assertSame('black', $r->json('state.current_player')); // c'est de nouveau à l'humain
        $this->assertGreaterThanOrEqual(3, $r->json('state.version')); // coup humain + au moins un coup de l'IA
        $this->assertGreaterThanOrEqual(2, Game::find($id)->moves()->count());
    }

    public function test_ai_reply_is_not_replayed_with_the_same_action_id(): void
    {
        $id = $this->createAi()->json('game_id');
        $payload = [
            'action_id' => (string) Str::uuid(),
            'version' => 1,
            'from' => ['row' => 1, 'col' => 2],
            'to' => ['row' => 2, 'col' => 2],
        ];

        $this->postJson("/api/games/$id/moves", $payload)->assertOk();
        $versionAfter = Game::find($id)->version;

        $this->postJson("/api/games/$id/moves", $payload)->assertOk()->assertJsonPath('replayed', true);

        $this->assertSame($versionAfter, Game::find($id)->version);
    }

    public function test_cannot_create_a_regular_game_against_a_bot(): void
    {
        $bot = app(BotUserProvider::class)->for(AiDifficulty::BEGINNER);

        Sanctum::actingAs($this->human);
        $this->postJson('/api/games', [
            'opponent_id' => $bot->id,
            'game_mode' => 'casual',
            'time_control' => 'unlimited',
        ])->assertStatus(422)->assertJsonValidationErrors(['opponent_id']);
    }

    public function test_a_bot_cannot_log_in(): void
    {
        $bot = app(BotUserProvider::class)->for(AiDifficulty::EXPERT);
        $bot->forceFill(['password' => Hash::make('secret12345')])->save();

        $this->postJson('/api/auth/login', ['email' => $bot->email, 'password' => 'secret12345'])
            ->assertStatus(422);
    }

    public function test_games_against_the_ai_never_touch_the_rankings(): void
    {
        $id = $this->createAi()->json('game_id');

        $this->postJson("/api/games/$id/resign", ['action_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('state.status', 'finished');

        $this->assertSame(0, Rating::count());
        $this->assertDatabaseCount('rating_changes', 0);
    }

    public function test_invalid_difficulty_is_rejected(): void
    {
        $this->createAi(['difficulty' => 'dieu'])
            ->assertStatus(422)->assertJsonValidationErrors(['difficulty']);
    }
}
