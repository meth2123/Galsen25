<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\ClockState;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\GameState;
use App\DTOs\Game\Move;
use App\DTOs\Game\MoveResult;
use App\DTOs\Game\Position;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Services\Game\BoardManager;
use App\Services\Game\GameClockService;
use App\Services\Game\GameEngine;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GameEngineTest extends TestCase
{
    use BuildsBoards;

    private GameEngine $engine;
    private BoardManager $bm;

    protected function setUp(): void
    {
        $this->engine = GameEngine::create();
        $this->bm = new BoardManager();
    }

    private function session(GameState $s): GameSession
    {
        $clock = (new GameClockService())->startClock(TimeControl::UNLIMITED, $s->currentPlayer, 0);

        return new GameSession($s, $clock, GameMode::CASUAL, TimeControl::UNLIMITED);
    }

    private function mv(int $fr, int $fc, int $tr, int $tc): Move
    {
        return new Move(new Position($fr, $fc), new Position($tr, $tc));
    }

    private function play(GameSession $s, PieceColor $p, Move $m, int $now = 0): MoveResult
    {
        return $this->engine->playMove($s, $p, $m, $s->state->version, $now);
    }

    private function startingGame(): GameSession
    {
        return $this->engine->startGame(GameMode::CASUAL, TimeControl::UNLIMITED, 0);
    }

    /** B1 peut capturer W1 (landing libre) ; W1 ne peut PAS capturer B1 (B4 bloque). */
    private function surplaceState(): GameState
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'B3', PieceColor::BLACK, 0, 0);
        $this->put($s, 'B4', PieceColor::BLACK, 0, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 4, 4);

        return $s;
    }

    private function chainState(): GameState
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 0, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 0);
        $this->put($s, 'W1', PieceColor::WHITE, 1, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 3, 2);
        $this->put($s, 'W3', PieceColor::WHITE, 4, 4);

        return $s;
    }

    public function test_start_valid_game(): void
    {
        $s = $this->engine->startGame(GameMode::RANKED, TimeControl::FIVE_MINUTES, 0);

        $this->assertSame(1, $s->state->version);
        $this->assertSame(GameStatus::ACTIVE, $s->state->status);
        $this->assertSame(PieceColor::BLACK, $s->state->currentPlayer);
        $this->assertSame(300000, $s->clock->blackMs);
    }

    public function test_rejects_forbidden_configuration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->engine->startGame(GameMode::RANKED, TimeControl::UNLIMITED, 0);
    }

    public function test_legal_move_is_applied_and_turn_switches(): void
    {
        $s = $this->startingGame();
        $r = $this->play($s, PieceColor::BLACK, $this->mv(1, 2, 2, 2));

        $this->assertTrue($r->accepted);
        $this->assertSame(2, $s->state->version);
        $this->assertSame(PieceColor::WHITE, $s->state->currentPlayer);
        $this->assertNotNull($this->bm->getPieceAt($s->state, new Position(2, 2)));
        $this->assertNull($this->bm->getPieceAt($s->state, new Position(1, 2)));
    }

    public function test_illegal_move_is_rejected_and_state_untouched(): void
    {
        $s = $this->startingGame();
        $r = $this->play($s, PieceColor::BLACK, $this->mv(1, 1, 2, 2)); // diagonale

        $this->assertFalse($r->accepted);
        $this->assertSame(1, $s->state->version);
        $this->assertNull($this->bm->getPieceAt($s->state, new Position(2, 2)));
    }

    public function test_wrong_player_is_rejected(): void
    {
        $s = $this->startingGame();

        $this->assertFalse($this->play($s, PieceColor::WHITE, $this->mv(3, 2, 2, 2))->accepted);
        $this->assertSame(1, $s->state->version);
    }

    public function test_stale_version_is_rejected(): void
    {
        $s = $this->startingGame();
        $r = $this->engine->playMove($s, PieceColor::BLACK, $this->mv(1, 2, 2, 2), 99, 0);

        $this->assertFalse($r->accepted);
        $this->assertSame(1, $s->state->version);
    }

    public function test_capture_executes_and_passes_turn(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 0);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 4, 4);
        $this->put($s, 'W3', PieceColor::WHITE, 4, 0);
        $session = $this->session($s);

        $r = $this->play($session, PieceColor::BLACK, $this->mv(1, 2, 3, 2));

        $this->assertTrue($r->accepted);
        $this->assertTrue($r->captured);
        $this->assertSame('W1', $r->capturedPieceId);
        $this->assertFalse($r->mustContinue);
        $this->assertSame(PieceColor::WHITE, $session->state->currentPlayer);
        $this->assertSame(2, $this->bm->countPieces($session->state, PieceColor::WHITE));
    }

    public function test_non_capturing_move_opens_surplace_window_and_opponent_claims(): void
    {
        $session = $this->session($this->surplaceState());

        $r = $this->play($session, PieceColor::BLACK, $this->mv(0, 0, 0, 1)); // B3 bouge, B1 aurait pu capturer

        $this->assertTrue($r->surplaceWindowOpened);
        $this->assertSame(GameStatus::SURPLACE_WINDOW, $session->state->status);
        $this->assertSame(PieceColor::WHITE, $session->state->currentPlayer);
        $this->assertSame(['B1'], $session->state->surplaceOptions['eligible']);

        // Pièce non éligible, ou mauvais joueur : refusé.
        $this->assertFalse($this->engine->claimSurplace($session, PieceColor::WHITE, 'B3', 2, 0)->accepted);
        $this->assertFalse($this->engine->claimSurplace($session, PieceColor::BLACK, 'B1', 2, 0)->accepted);

        $claim = $this->engine->claimSurplace($session, PieceColor::WHITE, 'B1', 2, 0);

        $this->assertTrue($claim->accepted);
        $this->assertNull($this->bm->findPiecePosition($session->state, 'B1'));
        $this->assertSame(2, $this->bm->countPieces($session->state, PieceColor::BLACK));
        $this->assertSame(GameStatus::ACTIVE, $session->state->status);
        $this->assertSame(PieceColor::WHITE, $session->state->currentPlayer);
        $this->assertSame(3, $session->state->version);
    }

    public function test_window_expires_when_claimant_plays_instead(): void
    {
        $session = $this->session($this->surplaceState());
        $this->play($session, PieceColor::BLACK, $this->mv(0, 0, 0, 1));

        $r = $this->play($session, PieceColor::WHITE, $this->mv(4, 4, 3, 4)); // blanc joue sans réclamer

        $this->assertTrue($r->accepted);
        $this->assertFalse($r->surplaceWindowOpened);
        $this->assertSame(GameStatus::ACTIVE, $session->state->status);
        $this->assertNull($session->state->surplaceOptions);
        $this->assertFalse($this->engine->claimSurplace($session, PieceColor::BLACK, 'B1', 3, 0)->accepted);
    }

    public function test_chain_is_forced_and_stopping_it_gives_surplace(): void
    {
        $session = $this->session($this->chainState());

        $r = $this->play($session, PieceColor::BLACK, $this->mv(0, 2, 2, 2));
        $this->assertTrue($r->mustContinue);
        $this->assertSame('B1', $session->state->activePieceId);
        $this->assertSame(PieceColor::BLACK, $session->state->currentPlayer);

        // Pas d'autre coup pendant la chaîne.
        $this->assertFalse($this->play($session, PieceColor::BLACK, $this->mv(0, 0, 0, 1))->accepted);

        $stop = $this->engine->endChain($session, PieceColor::BLACK, $session->state->version, 0);
        $this->assertTrue($stop->surplaceWindowOpened);
        $this->assertSame(['B1'], $session->state->surplaceOptions['eligible']);
        $this->assertSame(PieceColor::WHITE, $session->state->currentPlayer);

        $claim = $this->engine->claimSurplace($session, PieceColor::WHITE, 'B1', $session->state->version, 0);
        $this->assertTrue($claim->accepted);
        $this->assertTrue($this->bm->getPieceAt($session->state, new Position(0, 0))->isKing()); // dernière pièce noire
    }

    public function test_promotion_during_chain_and_chain_completion(): void
    {
        $session = $this->session($this->chainState());
        $this->play($session, PieceColor::BLACK, $this->mv(0, 2, 2, 2));

        $r = $this->play($session, PieceColor::BLACK, $this->mv(2, 2, 4, 2));

        $this->assertTrue($r->promoted);
        $this->assertFalse($r->mustContinue);
        $this->assertTrue($this->bm->getPieceAt($session->state, new Position(4, 2))->isKing());
        $this->assertNull($session->state->activePieceId);
        $this->assertSame(PieceColor::WHITE, $session->state->currentPlayer);
        $this->assertTrue($this->bm->getPieceAt($session->state, new Position(4, 4))->isKing()); // dernière pièce blanche
    }

    public function test_elimination_finishes_the_game(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'B2', PieceColor::BLACK, 0, 0);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $session = $this->session($s);

        $r = $this->play($session, PieceColor::BLACK, $this->mv(1, 2, 3, 2));

        $this->assertSame(PieceColor::BLACK, $r->gameResult->winner);
        $this->assertSame(GameResultReason::ELIMINATION, $r->gameResult->reason);
        $this->assertSame(GameStatus::FINISHED, $session->state->status);
        $this->assertNotNull($session->result);
        $this->assertFalse($this->play($session, PieceColor::WHITE, $this->mv(0, 0, 0, 1))->accepted);
    }

    public function test_one_piece_each_is_a_draw(): void
    {
        $s = $this->emptyState();
        $this->put($s, 'B1', PieceColor::BLACK, 1, 2);
        $this->put($s, 'W1', PieceColor::WHITE, 2, 2);
        $this->put($s, 'W2', PieceColor::WHITE, 4, 4);
        $session = $this->session($s);

        $r = $this->play($session, PieceColor::BLACK, $this->mv(1, 2, 3, 2));

        $this->assertTrue($r->gameResult->isDraw());
        $this->assertSame(GameStatus::FINISHED, $session->state->status);
    }

    public function test_resignation_gives_victory_to_opponent(): void
    {
        $s = $this->startingGame();

        $result = $this->engine->resign($s, PieceColor::WHITE, 0); // même hors de son tour

        $this->assertSame(PieceColor::BLACK, $result->winner);
        $this->assertSame(GameResultReason::RESIGNATION, $result->reason);
        $this->assertSame(GameStatus::FINISHED, $s->state->status);
        $this->assertFalse($this->play($s, PieceColor::BLACK, $this->mv(1, 2, 2, 2))->accepted);
    }

    public function test_timeout_exactly_at_deadline_is_a_loss_and_one_ms_before_is_not(): void
    {
        $late = $this->engine->startGame(GameMode::RANKED, TimeControl::FIVE_MINUTES, 0);
        $r = $this->engine->playMove($late, PieceColor::BLACK, $this->mv(1, 2, 2, 2), 1, 300000);

        $this->assertFalse($r->accepted);
        $this->assertSame(PieceColor::WHITE, $r->gameResult->winner);
        $this->assertSame(GameResultReason::TIMEOUT, $r->gameResult->reason);
        $this->assertSame(GameStatus::FINISHED, $late->state->status);

        $ok = $this->engine->startGame(GameMode::RANKED, TimeControl::FIVE_MINUTES, 0);
        $r2 = $this->engine->playMove($ok, PieceColor::BLACK, $this->mv(1, 2, 2, 2), 1, 299999);

        $this->assertTrue($r2->accepted);
        $this->assertSame(1, $ok->clock->blackMs);
        $this->assertSame(PieceColor::WHITE, $ok->clock->active);
    }

    public function test_check_timeout_without_any_action(): void
    {
        $s = $this->engine->startGame(GameMode::RANKED, TimeControl::TEN_MINUTES, 0);

        $this->assertNull($this->engine->checkTimeout($s, 599999));

        $result = $this->engine->checkTimeout($s, 600000);
        $this->assertSame(PieceColor::WHITE, $result->winner);
        $this->assertSame(GameStatus::FINISHED, $s->state->status);
    }

    public function test_get_state_serialization(): void
    {
        $arr = $this->engine->getState($this->startingGame(), 0);

        $this->assertCount(5, $arr['board']);
        $this->assertSame(1, $arr['version']);
        $this->assertSame('black', $arr['current_player']);
        $this->assertSame('active', $arr['status']);
        $this->assertNull($arr['board'][2][2]);
        $this->assertSame('black', $arr['board'][0][0]['color']);
        $this->assertNull($arr['clock']['black_ms']); // illimité
    }
}
