<?php

namespace Tests\Feature\Game;

use App\Actions\Game\StartGameAction;
use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use App\Events\Game\ChatMessagePosted;
use App\Models\ChatReport;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: Game, 1: User, 2: User} */
    private function humans(): array
    {
        [$a, $b] = User::factory()->count(2)->create()->all();

        return [app(StartGameAction::class)->execute($a, $b, GameMode::CASUAL, TimeControl::UNLIMITED), $a, $b];
    }

    private function say(User $u, Game $g, string $body)
    {
        Sanctum::actingAs($u);

        return $this->postJson("/api/games/{$g->id}/chat", ['body' => $body]);
    }

    public function test_players_exchange_messages_and_the_event_is_broadcast(): void
    {
        Event::fake([ChatMessagePosted::class]);
        [$game, $a, $b] = $this->humans();

        $this->say($a, $game, 'Bonjour !')->assertCreated()->assertJsonPath('body', 'Bonjour !');
        Event::assertDispatched(ChatMessagePosted::class, fn ($e) => $e->gameId === $game->id && $e->payload['body'] === 'Bonjour !');

        Sanctum::actingAs($b);
        $this->getJson("/api/games/{$game->id}/chat")
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('enabled_opponent', true)
            ->assertJsonCount(1, 'messages');
    }

    public function test_a_stranger_can_neither_read_nor_write(): void
    {
        [$game] = $this->humans();
        $stranger = User::factory()->create();

        $this->say($stranger, $game, 'coucou')->assertForbidden();
        Sanctum::actingAs($stranger);
        $this->getJson("/api/games/{$game->id}/chat")->assertForbidden();
    }

    public function test_unacceptable_messages_are_refused(): void
    {
        [$game, $a] = $this->humans();

        $this->say($a, $game, '   ')->assertStatus(422);
        $this->say($a, $game, str_repeat('a', 201))->assertStatus(422);
        $this->say($a, $game, 'regarde http://exemple.com')->assertStatus(422);
        $this->say($a, $game, 'va sur www.exemple')->assertStatus(422);
        $this->say($a, $game, 'espèce de CONNARD')->assertStatus(422);
        $this->say($a, $game, 'sale enculé')->assertStatus(422);

        $this->say($a, $game, 'une chance unique')->assertCreated(); // "unique" ne contient aucun mot interdit
    }

    public function test_html_is_stripped(): void
    {
        [$game, $a] = $this->humans();

        $this->say($a, $game, '<b>salut</b>')->assertCreated()->assertJsonPath('body', 'salut');
    }

    public function test_messages_are_rate_limited(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        [$game, $a] = $this->humans();

        $this->say($a, $game, 'un')->assertCreated();
        $this->say($a, $game, 'deux')->assertStatus(429);

        Carbon::setTestNow('2026-11-27 12:00:02');
        $this->say($a, $game, 'trois')->assertCreated();
    }

    public function test_chat_can_be_disabled_by_either_player(): void
    {
        [$game, $a, $b] = $this->humans();
        $b->forceFill(['chat_enabled' => false])->save();

        $this->say($a, $game, 'salut')->assertStatus(422)->assertJsonPath('error', 'Votre adversaire a désactivé le chat.');
        $this->say($b, $game, 'salut')->assertStatus(422)->assertJsonPath('error', 'Vous avez désactivé le chat.');

        Sanctum::actingAs($b);
        $this->getJson("/api/games/{$game->id}/chat")
            ->assertOk()->assertJsonPath('enabled_me', false)->assertJsonCount(0, 'messages');

        Sanctum::actingAs($a);
        $this->getJson("/api/games/{$game->id}/chat")->assertJsonPath('enabled_opponent', false);
    }

    public function test_no_chat_against_the_ai(): void
    {
        $u = User::factory()->create();
        Sanctum::actingAs($u);
        $id = $this->postJson('/api/ai/games', ['difficulty' => 'beginner', 'color' => 'black'])->json('game_id');

        $this->postJson("/api/games/$id/chat", ['body' => 'salut'])->assertStatus(422);
        $this->getJson("/api/games/$id/chat")->assertOk()->assertJsonPath('available', false);
    }

    public function test_guests_are_refused(): void
    {
        [$game] = $this->humans();
        $token = $this->postJson('/api/auth/guest')->json('token');

        $this->withToken($token)->getJson("/api/games/{$game->id}/chat")->assertForbidden();
    }

    public function test_reporting_a_message(): void
    {
        [$game, $a, $b] = $this->humans();
        $id = $this->say($a, $game, 'salut')->json('id');

        Sanctum::actingAs($b);
        $this->postJson("/api/games/{$game->id}/chat/$id/report")->assertOk();
        $this->postJson("/api/games/{$game->id}/chat/$id/report")->assertOk(); // idempotent
        $this->assertSame(1, ChatReport::count());

        Sanctum::actingAs($a);
        $this->postJson("/api/games/{$game->id}/chat/$id/report")->assertStatus(422); // son propre message

        [$other] = [app(StartGameAction::class)->execute($a, $b, GameMode::CASUAL, TimeControl::UNLIMITED)];
        Sanctum::actingAs($b);
        $this->postJson("/api/games/{$other->id}/chat/$id/report")->assertNotFound(); // message d'une autre partie
    }

    public function test_only_newer_messages_are_returned_with_after(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        [$game, $a, $b] = $this->humans();

        $first = $this->say($a, $game, 'un')->json('id');
        $this->say($b, $game, 'deux')->assertCreated();

        Sanctum::actingAs($a);
        $this->getJson("/api/games/{$game->id}/chat?after=$first")
            ->assertOk()->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.body', 'deux');
    }

    public function test_chat_setting_can_be_changed(): void
    {
        $a = User::factory()->create();
        Sanctum::actingAs($a);

        $this->putJson('/api/me/settings', ['chat_enabled' => false])->assertOk()->assertJsonPath('chat_enabled', false);
        $this->assertFalse((bool) User::find($a->id)->chat_enabled);

        $this->putJson('/api/me/settings', ['chat_enabled' => 'banane'])->assertStatus(422);
    }
}
