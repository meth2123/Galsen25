<?php

namespace Tests\Feature;

use App\Broadcasting\GameChannel;
use App\Broadcasting\SafeBroadcaster;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Pusher\Pusher;
use Tests\TestCase;

class SafeBroadcasterTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_broadcast_to_an_unreachable_server_never_throws(): void
    {
        $pusher = new Pusher('key', 'secret', '1', [
            'host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false, 'timeout' => 1,
        ]);

        (new SafeBroadcaster($pusher))->broadcast(['presence-game.1'], 'move.played', ['version' => 2]);

        $this->addToAssertionCount(1);
    }

    public function test_presence_channel_returns_member_info_only_for_participants(): void
    {
        [$a, $b] = User::factory()->count(2)->create()->all();
        $stranger = User::factory()->create();
        $game = app(\App\Actions\Game\StartGameAction::class)->execute(
            $a, $b, \App\Enums\Game\GameMode::CASUAL, \App\Enums\Game\TimeControl::UNLIMITED
        );

        $channel = new GameChannel();

        $this->assertSame(['id' => $a->id, 'name' => $a->name], $channel->join($a, $game->id));
        $this->assertFalse($channel->join($stranger, $game->id));
        $this->assertSame(2, GamePlayer::where('game_id', $game->id)->count());
    }

    public function test_broadcast_auth_requires_authentication(): void
    {
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => 'presence-game.1'])
            ->assertUnauthorized();
    }
}
