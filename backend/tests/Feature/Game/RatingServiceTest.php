<?php

namespace Tests\Feature\Game;

use App\Actions\Game\FinishGameAction;
use App\Actions\Game\ResignGameAction;
use App\Actions\Game\StartGameAction;
use App\DTOs\Game\GameResult;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Models\Game;
use App\Models\Rating;
use App\Models\RatingChange;
use App\Models\User;
use App\Services\Game\RatingService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RatingServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $black;
    private User $white;
    private RatingService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->black = User::factory()->create();
        $this->white = User::factory()->create();
        $this->svc = app(RatingService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function game(GameMode $mode, TimeControl $control): Game
    {
        return app(StartGameAction::class)->execute($this->black, $this->white, $mode, $control);
    }

    /** Marque la partie terminée sans passer par les actions (test direct du service). */
    private function finish(Game $game, ?PieceColor $winner): GameResult
    {
        $reason = $winner === null ? GameResultReason::DRAW_ONE_EACH : GameResultReason::ELIMINATION;
        $game->update(['status' => GameStatus::FINISHED, 'result_reason' => $reason, 'finished_at' => now()]);

        return new GameResult($winner, $reason);
    }

    private function rating(User $user, string $control): ?Rating
    {
        return Rating::where('user_id', $user->id)->where('time_control', $control)->first();
    }

    public function test_ranked_5m_win_updates_both_players_in_the_5m_ranking_only(): void
    {
        $game = $this->game(GameMode::RANKED, TimeControl::FIVE_MINUTES);
        $this->svc->updateRankings($game, $this->finish($game, PieceColor::BLACK));

        $b = $this->rating($this->black, '5m');
        $w = $this->rating($this->white, '5m');

        $this->assertGreaterThan(1500.0, $b->rating);
        $this->assertLessThan(1500.0, $w->rating);
        $this->assertSame(1, $b->wins);
        $this->assertSame(1, $w->losses);
        $this->assertSame(1, $b->games_played);
        $this->assertSame(2, Rating::count());
        $this->assertSame(0, Rating::where('time_control', '10m')->count());
    }

    public function test_ranked_10m_updates_the_10m_ranking_only(): void
    {
        $game = $this->game(GameMode::RANKED, TimeControl::TEN_MINUTES);
        $this->svc->updateRankings($game, $this->finish($game, PieceColor::WHITE));

        $this->assertSame(2, Rating::where('time_control', '10m')->count());
        $this->assertSame(0, Rating::where('time_control', '5m')->count());
        $this->assertGreaterThan(1500.0, $this->rating($this->white, '10m')->rating);
        $this->assertLessThan(1500.0, $this->rating($this->black, '10m')->rating);
    }

    public function test_a_draw_is_counted_for_both_players(): void
    {
        $game = $this->game(GameMode::RANKED, TimeControl::FIVE_MINUTES);
        $this->svc->updateRankings($game, $this->finish($game, null));

        foreach ([$this->black, $this->white] as $user) {
            $r = $this->rating($user, '5m');
            $this->assertSame(1, $r->draws);
            $this->assertSame(1, $r->games_played);
            $this->assertEqualsWithDelta(1500.0, $r->rating, 0.0001);
            $this->assertLessThan(350.0, $r->rating_deviation);
        }
    }

    public function test_casual_games_never_change_a_ranking_whatever_the_time_control(): void
    {
        foreach ([TimeControl::FIVE_MINUTES, TimeControl::TEN_MINUTES, TimeControl::UNLIMITED] as $control) {
            $game = $this->game(GameMode::CASUAL, $control);
            $result = $this->finish($game, PieceColor::BLACK);

            try {
                $this->svc->updateRankings($game, $result);
                $this->fail("Une partie non classée ({$control->value}) a été acceptée par le classement.");
            } catch (DomainException) {
            }
        }

        $this->assertSame(0, Rating::count());
        $this->assertSame(0, RatingChange::count());
    }

    public function test_unfinished_ranked_game_is_refused(): void
    {
        $game = $this->game(GameMode::RANKED, TimeControl::FIVE_MINUTES);

        $this->expectException(DomainException::class);
        $this->svc->updateRankings($game, new GameResult(PieceColor::BLACK, GameResultReason::ELIMINATION));
    }

    public function test_a_game_cannot_be_counted_twice(): void
    {
        $game = $this->game(GameMode::RANKED, TimeControl::FIVE_MINUTES);
        $result = $this->finish($game, PieceColor::BLACK);

        $this->assertFalse($this->svc->hasAlreadyBeenCounted($game));

        $this->svc->updateRankings($game, $result);
        $after = $this->rating($this->black, '5m')->rating;
        $this->svc->updateRankings($game, $result);

        $this->assertTrue($this->svc->hasAlreadyBeenCounted($game));
        $this->assertSame(1, $this->rating($this->black, '5m')->games_played);
        $this->assertEqualsWithDelta($after, $this->rating($this->black, '5m')->rating, 0.0000001);
        $this->assertSame(2, RatingChange::count());
    }

    public function test_finishing_a_ranked_game_through_actions_updates_rankings_once(): void
    {
        $game = $this->game(GameMode::RANKED, TimeControl::FIVE_MINUTES);

        app(ResignGameAction::class)->execute($game, $this->white); // le noir gagne

        $this->assertGreaterThan(1500.0, $this->rating($this->black, '5m')->rating);
        $this->assertLessThan(1500.0, $this->rating($this->white, '5m')->rating);

        app(FinishGameAction::class)->execute($game->fresh()); // rejeu : sans effet

        $this->assertSame(1, $this->rating($this->black, '5m')->games_played);
        $this->assertSame(2, RatingChange::count());
    }

    public function test_finishing_a_casual_game_through_actions_changes_no_ranking(): void
    {
        $game = $this->game(GameMode::CASUAL, TimeControl::UNLIMITED);

        app(ResignGameAction::class)->execute($game, $this->white);

        $this->assertSame(GameStatus::FINISHED, $game->fresh()->status);
        $this->assertSame(0, Rating::count());
        $this->assertSame(0, RatingChange::count());
    }

    public function test_timeout_in_a_ranked_game_updates_the_ranking(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');
        $this->game(GameMode::RANKED, TimeControl::FIVE_MINUTES);

        Carbon::setTestNow('2026-11-25 12:05:00'); // le noir (premier à jouer) n'a rien joué
        $this->artisan('game:check-timeouts')->assertExitCode(0);

        $this->assertGreaterThan(1500.0, $this->rating($this->white, '5m')->rating);
        $this->assertLessThan(1500.0, $this->rating($this->black, '5m')->rating);
        $this->assertSame(0, Rating::where('time_control', '10m')->count());
    }

    public function test_a_rating_row_for_unlimited_is_refused(): void
    {
        $this->expectException(DomainException::class);

        Rating::create([
            'user_id' => $this->black->id,
            'time_control' => TimeControl::UNLIMITED,
            'rating' => 1500.0,
            'rating_deviation' => 350.0,
            'volatility' => 0.06,
        ]);
    }

    public function test_leaderboard_is_ordered_and_separated_by_time_control(): void
    {
        $third = User::factory()->create();

        foreach ([[$this->black, '5m', 1600.0], [$this->white, '5m', 1700.0], [$third, '10m', 1800.0]] as [$user, $control, $value]) {
            Rating::create([
                'user_id' => $user->id,
                'time_control' => $control,
                'rating' => $value,
                'rating_deviation' => 80.0,
                'volatility' => 0.06,
                'games_played' => 3,
                'wins' => 2,
                'losses' => 1,
                'draws' => 0,
            ]);
        }

        Sanctum::actingAs($this->black);

        $five = $this->getJson('/api/leaderboards/5m')->assertOk()->assertJsonCount(2, 'players');
        $this->assertSame('5m', $five->json('time_control'));
        $this->assertSame($this->white->id, $five->json('players.0.user_id'));
        $this->assertSame(1, $five->json('players.0.rank'));
        $this->assertEqualsWithDelta(1700.0, $five->json('players.0.rating'), 0.01);

        $ten = $this->getJson('/api/leaderboards/10m')->assertOk()->assertJsonCount(1, 'players');
        $this->assertSame($third->id, $ten->json('players.0.user_id'));
    }

    public function test_only_5m_and_10m_leaderboards_exist(): void
    {
        Sanctum::actingAs($this->black);

        $this->getJson('/api/leaderboards/unlimited')->assertNotFound();
        $this->getJson('/api/leaderboards/3m')->assertNotFound();
    }

    public function test_leaderboard_is_public(): void
    {
        $this->getJson('/api/leaderboards/5m')->assertOk();
    }
}
