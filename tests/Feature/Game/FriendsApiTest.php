<?php

namespace Tests\Feature\Game;

use App\Models\Friendship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FriendsApiTest extends TestCase
{
    use RefreshDatabase;

    private function befriend(User $a, User $b): void
    {
        Friendship::create(['requester_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted']);
    }

    public function test_request_then_accept(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        Sanctum::actingAs($a);
        $this->postJson('/api/friends', ['user_id' => $b->id])->assertCreated()->assertJsonPath('status', 'pending');
        $this->postJson('/api/friends', ['user_id' => $b->id])->assertStatus(422); // déjà envoyée

        Sanctum::actingAs($b);
        $this->getJson('/api/friends')->assertOk()->assertJsonCount(1, 'incoming')->assertJsonCount(0, 'friends');
        $this->postJson("/api/friends/{$a->id}/accept")->assertOk();
        $this->getJson('/api/friends')->assertJsonCount(1, 'friends')->assertJsonCount(0, 'incoming');

        Sanctum::actingAs($a);
        $this->getJson('/api/friends')->assertJsonCount(1, 'friends')->assertJsonPath('friends.0.id', $b->id);
    }

    public function test_crossed_requests_make_friends_immediately(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        Sanctum::actingAs($a);
        $this->postJson('/api/friends', ['user_id' => $b->id])->assertCreated();

        Sanctum::actingAs($b);
        $this->postJson('/api/friends', ['user_id' => $a->id])->assertOk()->assertJsonPath('status', 'accepted');
    }

    public function test_cannot_add_yourself_a_bot_or_a_guest(): void
    {
        $a = User::factory()->create();
        $bot = User::factory()->create(['is_bot' => true]);
        $guest = User::factory()->create(['is_guest' => true]);

        Sanctum::actingAs($a);
        $this->postJson('/api/friends', ['user_id' => $a->id])->assertStatus(422);
        $this->postJson('/api/friends', ['user_id' => $bot->id])->assertStatus(422);
        $this->postJson('/api/friends', ['user_id' => $guest->id])->assertStatus(422);
    }

    public function test_search_finds_only_real_registered_players(): void
    {
        $me = User::factory()->create(['name' => 'Moi Meme']);
        User::factory()->create(['name' => 'Awa Diop']);
        User::factory()->create(['name' => 'Awa Bot', 'is_bot' => true]);
        User::factory()->create(['name' => 'Awa Invite', 'is_guest' => true]);

        Sanctum::actingAs($me);
        $this->getJson('/api/players/search?q=Awa')
            ->assertOk()
            ->assertJsonCount(1, 'players')
            ->assertJsonPath('players.0.name', 'Awa Diop')
            ->assertJsonPath('players.0.relation', 'none');

        $this->getJson('/api/players/search?q=a')->assertOk()->assertJsonCount(0, 'players'); // trop court
    }

    public function test_remove_friend(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->befriend($a, $b);

        Sanctum::actingAs($b);
        $this->deleteJson("/api/friends/{$a->id}")->assertOk();
        $this->getJson('/api/friends')->assertJsonCount(0, 'friends');
    }

    public function test_challenge_flow_between_friends(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->befriend($a, $b);

        Sanctum::actingAs($a);
        $code = $this->postJson("/api/friends/{$b->id}/challenge", ['time_control' => '5m', 'color' => 'white'])
            ->assertCreated()->json('code');

        Sanctum::actingAs($b);
        $this->getJson('/api/challenges')
            ->assertOk()
            ->assertJsonCount(1, 'received')
            ->assertJsonPath('received.0.code', $code);

        $gameId = $this->postJson('/api/private-games/join', ['code' => $code])->assertOk()->json('game_id');

        Sanctum::actingAs($a);
        $this->getJson('/api/challenges')
            ->assertJsonPath('sent.0.status', 'accepted')
            ->assertJsonPath('sent.0.game_id', $gameId);
    }

    public function test_cannot_challenge_a_non_friend(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        Sanctum::actingAs($a);
        $this->postJson("/api/friends/{$b->id}/challenge", ['time_control' => '5m'])->assertStatus(422);
    }

    public function test_a_challenge_is_reserved_to_its_target(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create()->all();
        $this->befriend($a, $b);

        Sanctum::actingAs($a);
        $code = $this->postJson("/api/friends/{$b->id}/challenge", ['time_control' => '5m'])->json('code');

        Sanctum::actingAs($c);
        $this->postJson('/api/private-games/join', ['code' => $code])->assertStatus(422);
    }

    public function test_decline_a_challenge(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $this->befriend($a, $b);

        Sanctum::actingAs($a);
        $code = $this->postJson("/api/friends/{$b->id}/challenge", ['time_control' => '5m'])->json('code');

        Sanctum::actingAs($b);
        $this->postJson("/api/challenges/$code/decline")->assertOk();
        $this->getJson('/api/challenges')->assertJsonCount(0, 'received');
        $this->postJson('/api/private-games/join', ['code' => $code])->assertStatus(422);
    }
}
