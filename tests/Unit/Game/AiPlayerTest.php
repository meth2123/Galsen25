<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\ClockState;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\GameState;
use App\Enums\Game\AiDifficulty;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Services\AI\AiPlayer;
use App\Services\Game\GameEngine;
use PHPUnit\Framework\TestCase;

class AiPlayerTest extends TestCase
{
    use BuildsBoards;

    private GameEngine $engine;

    protected function setUp(): void
    {
        $this->engine = GameEngine::create();
        mt_srand(7);
    }

    private function session(GameState $state): GameSession
    {
        return new GameSession($state, new ClockState(null, null, null, null), GameMode::CASUAL, TimeControl::UNLIMITED);
    }

    private function newGame(): GameSession
    {
        return $this->engine->startGame(GameMode::CASUAL, TimeControl::UNLIMITED, 0);
    }

    public function test_takes_the_winning_capture(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 0);
        $this->put($s, 'W2', PieceColor::WHITE, 4, 4);
        $this->put($s, 'W3', PieceColor::WHITE, 4, 0);

        $action = (new AiPlayer(300))->chooseAction($this->engine, $this->session($s), AiDifficulty::ADVANCED);

        $this->assertSame('move', $action['type']);
        $this->assertTrue($action['capture']);
        $this->assertSame([1, 2], [$action['move']->from->row, $action['move']->from->col]);
        $this->assertSame([3, 2], [$action['move']->to->row, $action['move']->to->col]);
    }

    public function test_choosing_an_action_never_modifies_the_session(): void
    {
        $session = $this->newGame();
        $before = json_encode($this->engine->getState($session, 0));

        (new AiPlayer(200))->chooseAction($this->engine, $session, AiDifficulty::ADVANCED);

        $this->assertSame($before, json_encode($this->engine->getState($session, 0)));
        $this->assertSame(1, $session->state->version);
    }

    public function test_every_difficulty_returns_a_playable_action(): void
    {
        foreach (AiDifficulty::cases() as $difficulty) {
            $session = $this->newGame();
            $ai = new AiPlayer(150);

            $action = $ai->chooseAction($this->engine, $session, $difficulty);
            $result = $ai->execute($this->engine, $session, $action);

            $this->assertTrue($result->accepted, "Niveau {$difficulty->value} : action refusée par le moteur.");
        }
    }

    public function test_expert_respects_its_time_budget(): void
    {
        $session = $this->newGame();

        $start = microtime(true);
        (new AiPlayer(300))->chooseAction($this->engine, $session, AiDifficulty::EXPERT);

        $this->assertLessThan(3.0, microtime(true) - $start);
    }

    public function test_ai_versus_ai_games_stay_legal_until_the_end(): void
    {
        $ai = new AiPlayer(40);

        foreach ([AiDifficulty::INTERMEDIATE, AiDifficulty::ADVANCED] as $second) {
            $session = $this->newGame();

            for ($ply = 0; $ply < 150 && $session->state->status !== GameStatus::FINISHED; $ply++) {
                $difficulty = $session->state->currentPlayer === PieceColor::BLACK ? AiDifficulty::INTERMEDIATE : $second;
                $version = $session->state->version;

                $action = $ai->chooseAction($this->engine, $session, $difficulty);
                $result = $ai->execute($this->engine, $session, $action);

                $this->assertTrue($result->accepted, "Coup de l'IA refusé au coup $ply : " . ($result->error ?? ''));
                $this->assertSame($version + 1, $session->state->version);
            }
        }
    }

    public function test_beginner_blunders_stay_legal(): void
    {
        $ai = new AiPlayer(40);
        $session = $this->newGame();

        for ($ply = 0; $ply < 60 && $session->state->status !== GameStatus::FINISHED; $ply++) {
            $action = $ai->chooseAction($this->engine, $session, AiDifficulty::BEGINNER);

            $this->assertTrue($ai->execute($this->engine, $session, $action)->accepted);
        }
    }
}
